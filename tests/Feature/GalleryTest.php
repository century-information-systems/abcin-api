<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\GalleryImage;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** CR-12 — the Content Manager's photo gallery and its public read side. */
class GalleryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Storage::fake('public');
    }

    public function test_the_public_endpoint_only_returns_published_photos(): void
    {
        $this->photo(['alt' => 'Published final', 'is_published' => true]);
        $this->photo(['alt' => 'Draft final']);

        $this->getJson('/api/v1/gallery')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.alt', 'Published final');
    }

    public function test_the_public_endpoint_filters_by_collection(): void
    {
        $this->photo(['collection' => 'championships', 'is_published' => true]);
        $this->photo(['collection' => 'para', 'is_published' => true]);

        $this->getJson('/api/v1/gallery?collection=para')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.collection', 'para');
    }

    public function test_the_public_resource_never_exposes_the_storage_path(): void
    {
        $this->photo(['is_published' => true]);

        $data = $this->getJson('/api/v1/gallery')->assertOk()->json('data.0');

        $this->assertArrayHasKey('imageUrl', $data);
        $this->assertArrayNotHasKey('image_path', $data);
    }

    public function test_a_content_manager_can_upload_publish_unpublish_and_delete_a_photo(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $create = $this->post('/api/v1/admin/gallery', [
            'image' => UploadedFile::fake()->image('final.jpg'),
            'alt' => 'Mixed doubles final',
            'collection' => 'championships',
            'year' => 2026,
        ], ['Accept' => 'application/json']);

        $create->assertStatus(201);
        $create->assertJsonPath('data.is_published', false); // uploaded as a draft
        $id = $create->json('data.id');

        $this->getJson('/api/v1/gallery')->assertOk()->assertJsonCount(0, 'data');

        $this->postJson("/api/v1/admin/gallery/{$id}/publish")->assertOk()->assertJsonPath('data.is_published', true);
        $this->getJson('/api/v1/gallery')->assertOk()->assertJsonCount(1, 'data');

        $this->postJson("/api/v1/admin/gallery/{$id}/unpublish")->assertOk()->assertJsonPath('data.is_published', false);
        $this->getJson('/api/v1/gallery')->assertOk()->assertJsonCount(0, 'data');

        $this->deleteJson("/api/v1/admin/gallery/{$id}")->assertOk();
        $this->assertDatabaseMissing('gallery_images', ['id' => $id]);
    }

    public function test_a_content_manager_can_edit_metadata_and_reorder_photos(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $first = $this->photo(['sort_order' => 0]);
        $second = $this->photo(['sort_order' => 1]);

        $this->patchJson("/api/v1/admin/gallery/{$first->id}", [
            'alt' => 'Retitled',
            'collection' => 'community',
            'caption' => 'Coaching clinic',
        ])->assertOk()->assertJsonPath('data.alt', 'Retitled');

        // Reorder rewrites sort_order from the array's own positions.
        $this->patchJson('/api/v1/admin/gallery/reorder', ['ordered_ids' => [$second->id, $first->id]])->assertOk();
        $this->assertSame(0, $second->fresh()->sort_order);
        $this->assertSame(1, $first->fresh()->sort_order);
    }

    public function test_only_the_content_manager_and_super_admin_can_manage_the_gallery(): void
    {
        $photo = $this->photo();

        Sanctum::actingAs($this->userWithRole(Role::Player));
        $this->getJson('/api/v1/admin/gallery')->assertForbidden();
        $this->deleteJson("/api/v1/admin/gallery/{$photo->id}")->assertForbidden();
        $this->post('/api/v1/admin/gallery/batch', [
            'images' => [UploadedFile::fake()->image('blocked.jpg')],
            'collection' => 'championships',
        ], ['Accept' => 'application/json'])->assertForbidden();

        Sanctum::actingAs($this->userWithRole(Role::SuperAdmin));
        $this->getJson('/api/v1/admin/gallery')->assertOk();
    }

    public function test_an_upload_needs_an_image_and_a_known_collection(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->postJson('/api/v1/admin/gallery', ['collection' => 'championships'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image', 'alt']);

        $this->post('/api/v1/admin/gallery', [
            'image' => UploadedFile::fake()->image('final.jpg'),
            'alt' => 'Final',
            'collection' => 'not-a-collection',
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['collection']);
    }

    public function test_a_content_manager_can_upload_several_photos_in_one_batch(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $response = $this->post('/api/v1/admin/gallery/batch', [
            'images' => [
                UploadedFile::fake()->image('first.jpg'),
                UploadedFile::fake()->image('second.png'),
            ],
            'alt' => 'Club finals',
            'caption' => 'Finals day in Abuja',
            'collection' => 'championships',
            'year' => 2026,
        ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('message', '2 photos uploaded.')
            ->assertJsonPath('data.0.alt', 'Club finals (1)')
            ->assertJsonPath('data.1.alt', 'Club finals (2)')
            ->assertJsonPath('data.0.caption', 'Finals day in Abuja')
            ->assertJsonPath('data.1.is_published', false);

        $this->assertDatabaseCount('gallery_images', 2);

        foreach (GalleryImage::all() as $image) {
            Storage::disk('public')->assertExists($image->image_path);
        }
    }

    public function test_a_batch_without_alt_text_derives_one_alt_from_each_file_name(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->post('/api/v1/admin/gallery/batch', [
            'images' => [
                UploadedFile::fake()->image('alpha-shot.jpg'),
                UploadedFile::fake()->image('beta_shot.png'),
            ],
            'collection' => 'community',
        ], ['Accept' => 'application/json'])
            ->assertStatus(201)
            ->assertJsonPath('data.0.alt', 'Alpha shot')
            ->assertJsonPath('data.1.alt', 'Beta shot');
    }

    public function test_a_batch_needs_at_least_one_valid_image_and_a_known_collection(): void
    {
        Sanctum::actingAs($this->userWithRole(Role::ContentManager));

        $this->postJson('/api/v1/admin/gallery/batch', ['collection' => 'championships'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['images']);

        $this->post('/api/v1/admin/gallery/batch', [
            'images' => [UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')],
            'collection' => 'not-a-collection',
        ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['images.0', 'collection']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function photo(array $attributes = []): GalleryImage
    {
        return GalleryImage::create(array_merge([
            'image_path' => 'gallery/1/photo.jpg',
            'alt' => 'A photo',
            'collection' => 'championships',
            'sort_order' => 0,
            'is_published' => false,
        ], $attributes));
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}
