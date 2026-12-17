<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ClubStatus;
use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\OfficialRole;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** CR-11 — the logged-out public clubs directory. */
class PublicClubTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_only_active_clubs_are_publicly_listed(): void
    {
        Club::factory()->create(['name' => 'Lagos Badminton Club']);
        Club::factory()->pending()->create(['name' => 'Pending BC']);
        Club::factory()->create(['name' => 'Suspended BC', 'status' => ClubStatus::Suspended]);

        $response = $this->getJson('/api/v1/public/clubs');

        $response->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Lagos Badminton Club');
    }

    public function test_the_public_club_resource_carries_no_private_fields(): void
    {
        $club = Club::factory()->create();

        $response = $this->getJson("/api/v1/public/clubs/{$club->id}");

        $response->assertOk();
        $data = $response->json('data');

        foreach (['email', 'phone', 'has_cac_document', 'dues_amount_kobo', 'registration_fee_paid'] as $privateField) {
            $this->assertArrayNotHasKey($privateField, $data);
        }
        $this->assertArrayHasKey('name', $data);
        $this->assertArrayHasKey('logo_url', $data);
        $this->assertArrayHasKey('in_good_standing', $data);
    }

    public function test_a_pending_club_is_not_publicly_reachable_by_id(): void
    {
        $club = Club::factory()->pending()->create();

        $this->getJson("/api/v1/public/clubs/{$club->id}")->assertNotFound();
    }

    public function test_excos_marked_public_appear_on_the_club_page_and_hidden_ones_do_not(): void
    {
        $club = Club::factory()->create();
        $club->officials()->create(['name' => 'Visible Secretary', 'role' => OfficialRole::Secretary, 'show_publicly' => true, 'sort_order' => 1]);
        $club->officials()->create(['name' => 'Hidden Treasurer', 'role' => OfficialRole::Treasurer, 'show_publicly' => false, 'sort_order' => 2]);

        $response = $this->getJson("/api/v1/public/clubs/{$club->id}");

        $names = collect($response->json('data.excos'))->pluck('name')->all();
        $this->assertContains('Visible Secretary', $names);
        $this->assertNotContains('Hidden Treasurer', $names);
    }

    public function test_the_public_directory_can_be_searched_and_filtered_by_state(): void
    {
        Club::factory()->create(['name' => 'Lagos Badminton Club', 'state' => 'Lagos']);
        Club::factory()->create(['name' => 'Kano Smashers', 'state' => 'Kano']);

        $this->getJson('/api/v1/public/clubs?search=Lagos')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/public/clubs?state=Kano')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Kano Smashers');
    }

    public function test_the_public_club_page_reports_its_roster_breakdown(): void
    {
        $club = Club::factory()->create(['status' => ClubStatus::Active]);

        foreach ([['active', 'female'], ['active', 'male'], ['veteran', ''], ['veteran', null]] as [$category, $gender]) {
            $player = Player::factory()->create(['category' => $category, 'gender' => $gender]);
            Membership::factory()->create([
                'player_id' => $player->id, 'club_id' => $club->id,
                'type' => MembershipType::Primary, 'status' => MembershipStatus::Approved,
            ]);
        }

        $stats = $this->getJson("/api/v1/public/clubs/{$club->id}")->assertOk()->json('data.member_stats');

        $this->assertSame(2, $stats['by_category']['active']);
        $this->assertSame(2, $stats['by_category']['veteran']);
        // '' and null are one bucket, and the counts are summed not replaced.
        $this->assertSame(2, $stats['by_gender']['Not recorded']);
        $this->assertSame(1, $stats['by_gender']['female']);
    }

    public function test_the_roster_breakdown_adds_up_to_the_members_count(): void
    {
        $club = Club::factory()->create(['status' => ClubStatus::Active]);
        foreach (Player::factory()->count(3)->create() as $player) {
            Membership::factory()->create([
                'player_id' => $player->id, 'club_id' => $club->id,
                'type' => MembershipType::Primary, 'status' => MembershipStatus::Approved,
            ]);
        }

        $body = $this->getJson("/api/v1/public/clubs/{$club->id}")->assertOk()->json('data');

        $this->assertSame(3, $body['members_count']);
        $this->assertSame(3, array_sum($body['member_stats']['by_gender']));
        $this->assertSame(3, array_sum($body['member_stats']['by_category']));
    }

    /** The breakdown is counts only — it must not become a way to list names. */
    public function test_the_roster_breakdown_exposes_no_player_identities(): void
    {
        $club = Club::factory()->create(['status' => ClubStatus::Active]);
        $player = Player::factory()->create(['name' => 'Amina Yusuf', 'email' => 'amina@example.com']);
        Membership::factory()->create([
            'player_id' => $player->id, 'club_id' => $club->id,
            'type' => MembershipType::Primary, 'status' => MembershipStatus::Approved,
        ]);

        $encoded = (string) json_encode($this->getJson("/api/v1/public/clubs/{$club->id}")->json('data.member_stats'));

        $this->assertStringNotContainsString('Amina', $encoded);
        $this->assertStringNotContainsString('amina@example.com', $encoded);
    }
}
