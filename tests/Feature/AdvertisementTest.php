<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\AdPlacement;
use App\Enums\Role;
use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Paid adverts: the admin CRUD, validation of image shapes and the public live read. */
class AdvertisementTest extends TestCase
{
    use RefreshDatabase;

    private const JSON = ['Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('public');
        Cache::flush();
    }

    // ── Access ──────────────────────────────────────────────────────

    public function test_only_the_content_manager_and_super_admin_can_manage_adverts(): void
    {
        $advert = $this->advert();

        $this->getJson('/api/v1/admin/advertisements')->assertUnauthorized();

        Sanctum::actingAs($this->userWithRole(Role::Player));
        $this->getJson('/api/v1/admin/advertisements')->assertForbidden();
        $this->getJson('/api/v1/admin/advertisements/placements')->assertForbidden();
        $this->postJson("/api/v1/admin/advertisements/{$advert->id}/pause")->assertForbidden();
        $this->deleteJson("/api/v1/admin/advertisements/{$advert->id}")->assertForbidden();
        $this->post('/api/v1/admin/advertisements', $this->payload(), self::JSON)->assertForbidden();

        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $this->getJson('/api/v1/admin/advertisements')->assertOk();

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $this->getJson('/api/v1/admin/advertisements')->assertOk();
    }

    public function test_the_placement_specification_is_served_to_the_admin_form(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $response = $this->getJson('/api/v1/admin/advertisements/placements')->assertOk()->assertJsonCount(4, 'data');

        $banner = collect($response->json('data'))->firstWhere('key', 'homepage_banner');
        $this->assertSame(['width' => 1200, 'height' => 300], $banner['desktop']);
        $this->assertSame(['width' => 800, 'height' => 400], $banner['mobile']);
        $this->assertTrue($banner['mobile_required']);
        $this->assertSame(5, $banner['max_live']);
    }

    // ── Create and validation ───────────────────────────────────────

    public function test_a_content_manager_can_create_an_advert(): void
    {
        $manager = $this->userWithRole(Role::ContentManager);
        Sanctum::actingAs($manager);

        $response = $this->post('/api/v1/admin/advertisements', $this->payload(), self::JSON)
            ->assertCreated()
            ->assertJsonPath('data.placement', 'homepage_banner')
            ->assertJsonPath('data.starts_on', '2026-12-20')
            ->assertJsonPath('data.ends_on', '2026-12-31')
            ->assertJsonPath('data.notes', 'Paid by transfer, ref 4471');

        $advert = Advertisement::findOrFail($response->json('data.id'));

        $this->assertSame($manager->id, $advert->created_by);
        Storage::disk('public')->assertExists($advert->image_path);
        Storage::disk('public')->assertExists($advert->mobile_image_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'advertisement.created', 'subject_id' => (string) $advert->id]);
    }

    public function test_dates_are_lagos_calendar_days_stored_as_utc(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $id = $this->post('/api/v1/admin/advertisements', $this->payload(), self::JSON)->assertCreated()->json('data.id');
        $advert = Advertisement::findOrFail($id);

        // 00:00 WAT (UTC+1) on 20 Dec is 23:00 UTC on 19 Dec; 23:59:59 WAT on 31 Dec is 22:59:59 UTC.
        $this->assertSame('2026-12-19 23:00:00', $advert->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-31 22:59:59', $advert->ends_at->utc()->format('Y-m-d H:i:s'));
    }

    public function test_an_image_with_the_wrong_shape_is_rejected(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->post('/api/v1/admin/advertisements', $this->payload([
            'image' => UploadedFile::fake()->image('square.jpg', 1000, 1000),
        ]), self::JSON)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }

    public function test_an_image_within_two_percent_of_the_ratio_is_accepted(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        // 1200 x 306 is a 2% taller 4:1, still inside the tolerance.
        $this->post('/api/v1/admin/advertisements', $this->payload([
            'image' => UploadedFile::fake()->image('banner.jpg', 1200, 306),
        ]), self::JSON)->assertCreated();
    }

    public function test_an_image_narrower_than_the_target_is_rejected(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->post('/api/v1/admin/advertisements', $this->payload([
            'image' => UploadedFile::fake()->image('small.jpg', 600, 150),
        ]), self::JSON)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);
    }

    public function test_banner_and_strip_need_a_mobile_image_but_sidebar_and_sponsor_do_not(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->post('/api/v1/admin/advertisements', $this->payload(['mobile_image' => null]), self::JSON)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mobile_image']);

        $this->post('/api/v1/admin/advertisements', $this->payload([
            'placement' => 'footer_strip',
            'image' => UploadedFile::fake()->image('strip.jpg', 1456, 180),
            'mobile_image' => null,
        ]), self::JSON)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mobile_image']);

        $this->post('/api/v1/admin/advertisements', $this->payload([
            'placement' => 'sidebar',
            'image' => UploadedFile::fake()->image('box.jpg', 600, 500),
            'mobile_image' => null,
        ]), self::JSON)->assertCreated();

        $this->post('/api/v1/admin/advertisements', $this->payload([
            'placement' => 'sponsor_logo',
            'image' => UploadedFile::fake()->image('logo.png', 400, 200),
            'mobile_image' => null,
        ]), self::JSON)->assertCreated();
    }

    public function test_an_advert_needs_valid_dates_a_known_placement_and_an_https_link(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->postJson('/api/v1/admin/advertisements', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'advertiser', 'placement', 'image', 'alt_text', 'starts_on', 'ends_on']);

        $this->post('/api/v1/admin/advertisements', $this->payload(['ends_on' => '2026-12-19']), self::JSON)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_on']);

        $this->post('/api/v1/admin/advertisements', $this->payload(['placement' => 'popup']), self::JSON)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['placement']);

        $this->post('/api/v1/admin/advertisements', $this->payload(['link_url' => 'http://insecure.example.com']), self::JSON)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['link_url']);
    }

    // ── Update, pause, delete ───────────────────────────────────────

    public function test_updating_details_keeps_the_existing_images(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $advert = $this->advert();
        $path = $advert->image_path;

        $this->patchJson("/api/v1/admin/advertisements/{$advert->id}", ['title' => 'Renamed', 'priority' => 9])
            ->assertOk()
            ->assertJsonPath('data.title', 'Renamed')
            ->assertJsonPath('data.priority', 9);

        $this->assertSame($path, $advert->fresh()->image_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'advertisement.updated']);
    }

    public function test_replacing_an_image_deletes_the_old_file(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $advert = $this->advert();
        $old = $advert->image_path;
        Storage::disk('public')->put($old, 'old');

        $this->post("/api/v1/admin/advertisements/{$advert->id}", [
            '_method' => 'PATCH',
            'image' => UploadedFile::fake()->image('new.jpg', 1200, 300),
        ], self::JSON)->assertOk();

        $new = $advert->fresh()->image_path;
        $this->assertNotSame($old, $new);
        Storage::disk('public')->assertExists($new);
        Storage::disk('public')->assertMissing($old);
    }

    public function test_changing_the_placement_needs_fresh_images_and_the_dates_must_stay_in_order(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $advert = $this->advert();

        $this->patchJson("/api/v1/admin/advertisements/{$advert->id}", ['placement' => 'sidebar'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image']);

        // The stored start date is 2026-12-20, so ending on the 10th is invalid.
        $this->patchJson("/api/v1/admin/advertisements/{$advert->id}", ['ends_on' => '2026-12-10'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['ends_on']);
    }

    public function test_moving_to_a_placement_without_a_mobile_variant_drops_the_mobile_image(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $advert = $this->advert();
        $mobile = $advert->mobile_image_path;
        Storage::disk('public')->put($mobile, 'mobile');

        $this->post("/api/v1/admin/advertisements/{$advert->id}", [
            '_method' => 'PATCH',
            'placement' => 'sidebar',
            'image' => UploadedFile::fake()->image('box.jpg', 600, 500),
        ], self::JSON)->assertOk()->assertJsonPath('data.mobile_image_url', null);

        $this->assertNull($advert->fresh()->mobile_image_path);
        Storage::disk('public')->assertMissing($mobile);
    }

    public function test_pausing_and_resuming_toggles_the_live_status(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $advert = $this->advert(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $this->getJson('/api/v1/admin/advertisements?status=live')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/admin/advertisements/{$advert->id}/pause")
            ->assertOk()
            ->assertJsonPath('data.status', 'paused');
        $this->getJson('/api/v1/admin/advertisements?status=paused')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/admin/advertisements/{$advert->id}/resume")
            ->assertOk()
            ->assertJsonPath('data.status', 'live');
    }

    public function test_deleting_an_advert_removes_its_files(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $advert = $this->advert();
        // Real uploads live in advertisements/{id}/, the folder the delete removes.
        $advert->update([
            'image_path' => "advertisements/{$advert->id}/banner.jpg",
            'mobile_image_path' => "advertisements/{$advert->id}/mobile.jpg",
        ]);
        Storage::disk('public')->put($advert->image_path, 'x');
        Storage::disk('public')->put($advert->mobile_image_path, 'x');

        $this->deleteJson("/api/v1/admin/advertisements/{$advert->id}")->assertOk();

        $this->assertDatabaseMissing('advertisements', ['id' => $advert->id]);
        Storage::disk('public')->assertMissing($advert->image_path);
        Storage::disk('public')->assertMissing($advert->mobile_image_path);
    }

    public function test_the_admin_list_filters_by_status_placement_and_search(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->advert(['title' => 'Live one', 'advertiser' => 'Acme', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $this->advert(['title' => 'Future one', 'advertiser' => 'Globex', 'starts_at' => now()->addDays(3), 'ends_at' => now()->addDays(9)]);
        $this->advert(['title' => 'Old one', 'advertiser' => 'Initech', 'starts_at' => now()->subDays(9), 'ends_at' => now()->subDays(3), 'placement' => AdPlacement::Sidebar]);

        $this->getJson('/api/v1/admin/advertisements?status=live')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Live one');
        $this->getJson('/api/v1/admin/advertisements?status=scheduled')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Future one');
        $this->getJson('/api/v1/admin/advertisements?status=expired')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Old one');
        $this->getJson('/api/v1/admin/advertisements?placement=sidebar')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/advertisements?search=globex')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Future one');
        $this->getJson('/api/v1/admin/advertisements?status=bogus')->assertUnprocessable();
    }

    // ── Public read ─────────────────────────────────────────────────

    public function test_the_public_endpoint_only_returns_live_adverts_grouped_by_placement(): void
    {
        $this->advert(['title' => 'Live', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $this->advert(['title' => 'Paused', 'is_active' => false, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        $this->advert(['title' => 'Scheduled', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDays(5)]);
        $this->advert(['title' => 'Expired', 'starts_at' => now()->subDays(5), 'ends_at' => now()->subDay()]);

        $response = $this->getJson('/api/v1/advertisements')->assertOk();

        $response->assertJsonCount(1, 'data.homepage_banner');
        $this->assertSame([], $response->json('data.sidebar'));
        $this->assertSame([], $response->json('data.footer_strip'));
        $this->assertSame([], $response->json('data.sponsor_logo'));
    }

    public function test_the_public_endpoint_never_exposes_internal_fields(): void
    {
        $this->advert(['notes' => 'Secret payment ref', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $item = $this->getJson('/api/v1/advertisements')->assertOk()->json('data.homepage_banner.0');

        foreach (['image_url', 'mobile_image_url', 'alt_text', 'link_url', 'placement'] as $key) {
            $this->assertArrayHasKey($key, $item);
        }

        foreach (['notes', 'image_path', 'starts_at', 'ends_at', 'is_active', 'title', 'advertiser'] as $key) {
            $this->assertArrayNotHasKey($key, $item);
        }
    }

    public function test_the_homepage_banner_is_capped_at_five_by_priority(): void
    {
        foreach (range(1, 7) as $priority) {
            $this->advert(['priority' => $priority, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);
        }

        $banners = $this->getJson('/api/v1/advertisements')->assertOk()->json('data.homepage_banner');

        $this->assertCount(5, $banners);
        $this->assertSame([7, 6, 5, 4, 3], array_column($banners, 'priority'));
    }

    public function test_an_admin_write_clears_the_cached_public_list(): void
    {
        $advert = $this->advert(['starts_at' => now()->subDay(), 'ends_at' => now()->addDay()]);

        $this->getJson('/api/v1/advertisements')->assertJsonCount(1, 'data.homepage_banner');

        Sanctum::actingAs($this->userWithRole(Role::ContentManager));
        $this->postJson("/api/v1/admin/advertisements/{$advert->id}/pause")->assertOk();

        $this->getJson('/api/v1/advertisements')->assertJsonCount(0, 'data.homepage_banner');
    }

    // ── Helpers ─────────────────────────────────────────────────────

    /**
     * A valid create payload for the homepage banner; override or null-out keys per test.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_filter(array_merge([
            'title' => 'Summer campaign',
            'advertiser' => 'Acme Sports',
            'placement' => 'homepage_banner',
            'image' => UploadedFile::fake()->image('banner.jpg', 1200, 300),
            'mobile_image' => UploadedFile::fake()->image('banner-mobile.jpg', 800, 400),
            'alt_text' => 'Acme Sports summer sale',
            'link_url' => 'https://acme.example.com',
            'starts_on' => '2026-12-20',
            'ends_on' => '2026-12-31',
            'priority' => 5,
            'notes' => 'Paid by transfer, ref 4471',
        ], $overrides), fn ($value) => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function advert(array $attributes = []): Advertisement
    {
        static $counter = 0;
        $counter++;

        return Advertisement::create(array_merge([
            'title' => "Advert {$counter}",
            'advertiser' => 'Acme',
            'placement' => AdPlacement::HomepageBanner,
            'image_path' => "advertisements/{$counter}/banner.jpg",
            'mobile_image_path' => "advertisements/{$counter}/mobile.jpg",
            'alt_text' => 'An advert',
            'starts_at' => '2026-12-19 23:00:00',
            'ends_at' => '2026-12-31 22:59:59',
            'priority' => 0,
            'is_active' => true,
        ], $attributes));
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}
