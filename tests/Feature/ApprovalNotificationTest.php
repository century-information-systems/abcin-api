<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Enums\MembershipType;
use App\Enums\Role;
use App\Mail\ClubApprovedMail;
use App\Mail\MembershipApprovedMail;
use App\Mail\PlayerVerifiedMail;
use App\Models\Club;
use App\Models\Membership;
use App\Models\Payment;
use App\Models\Player;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\ClubService;
use App\Services\PlayerService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Approval used to be silent — all three of these paths only wrote a line to
 * the log, so nobody outside the admin screen knew a decision had been made.
 */
class ApprovalNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        Mail::fake();
    }

    public function test_approving_a_club_emails_its_login_address(): void
    {
        $owner = User::factory()->create(['email' => 'chair@lagosbadminton.test']);
        $club = Club::factory()->create(['user_id' => $owner->id, 'status' => 'pending']);
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);

        app(ClubService::class)->approve($club);

        Mail::assertQueued(
            ClubApprovedMail::class,
            fn (ClubApprovedMail $mail) => $mail->hasTo('chair@lagosbadminton.test') && $mail->club->id === $club->id,
        );
    }

    public function test_approving_a_club_with_no_login_email_sends_nothing(): void
    {
        $owner = User::factory()->create(['email' => null]);
        $club = Club::factory()->create(['user_id' => $owner->id, 'status' => 'pending']);
        Payment::factory()->registration()->create([
            'payable_type' => Club::class, 'payable_id' => $club->id, 'club_id' => $club->id,
        ]);

        app(ClubService::class)->approve($club);

        Mail::assertNothingQueued();
        $this->assertSame('active', $club->fresh()->status->value);
    }

    public function test_approving_a_membership_emails_the_player(): void
    {
        $player = Player::factory()->create(['email' => 'amina@example.com']);
        $membership = Membership::factory()->create([
            'player_id' => $player->id,
            'club_id' => Club::factory()->create()->id,
            'type' => MembershipType::Primary,
            'status' => MembershipStatus::Pending,
        ]);

        app(ApprovalService::class)->approveMembership($membership);

        Mail::assertQueued(
            MembershipApprovedMail::class,
            fn (MembershipApprovedMail $mail) => $mail->hasTo('amina@example.com'),
        );
    }

    public function test_verifying_a_player_emails_them_their_new_player_id(): void
    {
        $player = Player::factory()->create([
            'email' => 'tunde@example.com',
            'nin' => '12345678901',
            'status' => 'pending',
            'player_code' => null,
        ]);

        $verified = app(PlayerService::class)->verify($player, $this->userWithRole(Role::SuperAdmin));

        $this->assertNotNull($verified->player_code);
        Mail::assertQueued(
            PlayerVerifiedMail::class,
            fn (PlayerVerifiedMail $mail) => $mail->hasTo('tunde@example.com')
                && $mail->player->player_code === $verified->player_code,
        );
    }

    public function test_a_player_with_no_email_is_still_verified(): void
    {
        $player = Player::factory()->create(['email' => null, 'nin' => '12345678901', 'status' => 'pending']);

        app(PlayerService::class)->verify($player, $this->userWithRole(Role::SuperAdmin));

        Mail::assertNothingQueued();
        $this->assertSame('active', $player->fresh()->status);
    }

    /**
     * The decision must survive a broken mailer — these sends sit outside the
     * transaction and swallow their own failures for exactly this reason.
     */
    public function test_a_failing_mailer_does_not_undo_the_approval(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP connection refused'));

        $player = Player::factory()->create([
            'email' => 'tunde@example.com',
            'nin' => '12345678901',
            'status' => 'pending',
        ]);

        app(PlayerService::class)->verify($player, $this->userWithRole(Role::SuperAdmin));

        $fresh = $player->fresh();
        $this->assertSame('active', $fresh->status);
        $this->assertNotNull($fresh->player_code);
    }

    private function userWithRole(Role $role): User
    {
        return User::factory()->create(['status' => 'active'])->assignRole($role->value);
    }
}
