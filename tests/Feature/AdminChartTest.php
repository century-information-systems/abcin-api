<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\Role;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The customisable Super Admin dashboard chart. */
class AdminChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Mail::fake();
    }

    public function test_only_a_super_admin_can_read_the_chart(): void
    {
        Sanctum::actingAs(User::factory()->create(['status' => 'active'])->assignRole(Role::Secretary->value));

        $this->getJson('/api/v1/admin/dashboard/chart?metric=players&group_by=gender')->assertForbidden();
    }

    public function test_players_can_be_grouped_by_gender(): void
    {
        Sanctum::actingAs($this->admin());
        Player::factory()->count(3)->create(['gender' => 'female']);
        Player::factory()->count(2)->create(['gender' => 'male']);

        $response = $this->getJson('/api/v1/admin/dashboard/chart?metric=players&group_by=gender')->assertOk();

        $this->assertSame('Gender', $response->json('data.label'));
        $this->assertSame(
            ['Female' => 3, 'Male' => 2],
            collect($response->json('data.rows'))->pluck('count', 'label')->all(),
        );
    }

    /**
     * Imported players carry '' rather than null for gender — both have to
     * land in one bucket, and it has to be visible rather than dropped, or
     * the chart quietly misrepresents how much data is actually missing.
     */
    public function test_players_with_no_gender_are_shown_as_their_own_bucket(): void
    {
        Sanctum::actingAs($this->admin());
        Player::factory()->create(['gender' => 'female']);
        Player::factory()->create(['gender' => '']);
        Player::factory()->create(['gender' => null]);

        $rows = collect($this->getJson('/api/v1/admin/dashboard/chart?metric=players&group_by=gender')
            ->assertOk()->json('data.rows'))->pluck('count', 'label');

        $this->assertSame(2, $rows['Not recorded']);
        $this->assertSame(1, $rows['Female']);
    }

    public function test_clubs_can_be_grouped_by_state(): void
    {
        Sanctum::actingAs($this->admin());
        Club::factory()->count(2)->create(['state' => 'Lagos']);
        Club::factory()->create(['state' => 'Kano']);

        $rows = collect($this->getJson('/api/v1/admin/dashboard/chart?metric=clubs&group_by=state')
            ->assertOk()->json('data.rows'))->pluck('count', 'label');

        $this->assertSame(2, $rows['Lagos']);
        $this->assertSame(1, $rows['Kano']);
    }

    public function test_clubs_roll_up_into_geopolitical_zones(): void
    {
        Sanctum::actingAs($this->admin());
        Club::factory()->create(['state' => 'Lagos']);   // South West
        Club::factory()->create(['state' => 'Ogun']);    // South West
        Club::factory()->create(['state' => 'Kano']);    // North West

        $rows = collect($this->getJson('/api/v1/admin/dashboard/chart?metric=clubs&group_by=zone')
            ->assertOk()->json('data.rows'))->pluck('count', 'label');

        $this->assertSame(2, $rows['South West']);
        $this->assertSame(1, $rows['North West']);
        // Every zone is present so an empty one reads as zero, not missing.
        $this->assertSame(0, $rows['South East']);
    }

    /** A player's state comes through their club, not off the player row. */
    public function test_players_are_grouped_by_their_clubs_state(): void
    {
        Sanctum::actingAs($this->admin());
        $lagos = Club::factory()->create(['state' => 'Lagos']);
        $player = Player::factory()->create();
        Membership::factory()->create([
            'player_id' => $player->id, 'club_id' => $lagos->id,
            'type' => MembershipType::Primary, 'status' => MembershipStatus::Approved,
        ]);
        Player::factory()->create(); // no club

        $rows = collect($this->getJson('/api/v1/admin/dashboard/chart?metric=players&group_by=state')
            ->assertOk()->json('data.rows'))->pluck('count', 'label');

        $this->assertSame(1, $rows['Lagos']);
        $this->assertSame(1, $rows['No club yet']);
    }

    /** Two memberships must not make one player count twice. */
    public function test_a_player_in_two_clubs_is_counted_once_per_bucket(): void
    {
        Sanctum::actingAs($this->admin());
        $player = Player::factory()->create();
        foreach (Club::factory()->count(2)->create(['state' => 'Lagos']) as $index => $club) {
            Membership::factory()->create([
                'player_id' => $player->id, 'club_id' => $club->id,
                'type' => $index === 0 ? MembershipType::Primary : MembershipType::Secondary,
                'status' => MembershipStatus::Approved,
            ]);
        }

        $rows = collect($this->getJson('/api/v1/admin/dashboard/chart?metric=players&group_by=state')
            ->assertOk()->json('data.rows'))->pluck('count', 'label');

        $this->assertSame(1, $rows['Lagos']);
    }

    /** A long tail would make the chart unreadable, but the total must still add up. */
    public function test_a_long_tail_of_states_is_rolled_into_other(): void
    {
        Sanctum::actingAs($this->admin());
        foreach (['Lagos', 'Kano', 'Rivers', 'Oyo', 'Ogun'] as $state) {
            Club::factory()->create(['state' => $state]);
        }

        $rows = collect($this->getJson('/api/v1/admin/dashboard/chart?metric=clubs&group_by=state&limit=3')
            ->assertOk()->json('data.rows'));

        $this->assertCount(4, $rows);
        $this->assertStringStartsWith('Other', $rows->last()['label']);
        $this->assertSame(5, $rows->sum('count'));
    }

    public function test_the_month_axis_includes_months_with_no_rows(): void
    {
        Sanctum::actingAs($this->admin());
        Player::factory()->create();

        $rows = collect($this->getJson('/api/v1/admin/dashboard/chart?metric=players&group_by=month')
            ->assertOk()->json('data.rows'));

        $this->assertCount(12, $rows);
        $this->assertSame(1, $rows->last()['count']);
        $this->assertSame(0, $rows->first()['count']);
    }

    public function test_an_unsupported_combination_is_refused(): void
    {
        Sanctum::actingAs($this->admin());

        // Clubs have no gender.
        $this->getJson('/api/v1/admin/dashboard/chart?metric=clubs&group_by=gender')->assertStatus(422);
    }

    /** group_by reaches selectRaw(), so it is an allow-list, not a passthrough. */
    public function test_an_injected_group_by_is_rejected(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/dashboard/chart?metric=players&group_by=id)+--')
            ->assertStatus(422)->assertJsonValidationErrors('group_by');
    }

    public function test_the_options_endpoint_describes_the_picker(): void
    {
        Sanctum::actingAs($this->admin());

        $response = $this->getJson('/api/v1/admin/dashboard/chart-options')->assertOk();

        $this->assertSame(['players', 'clubs'], collect($response->json('data.metrics'))->pluck('value')->all());
        $gender = collect($response->json('data.groupings'))->firstWhere('value', 'gender');
        $this->assertSame(['players'], $gender['metrics']);
    }

    private function admin(): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole(Role::SuperAdmin->value);
    }
}
