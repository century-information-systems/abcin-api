<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\Role;
use App\Models\Club;
use App\Models\NewsArticle;
use App\Models\Payment;
use App\Models\Player;
use App\Models\Tournament;
use App\Models\TournamentPayment;
use App\Models\User;
use App\Services\ClubService;
use App\Services\NewsService;
use App\Services\PaymentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminInsightsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::SuperAdmin->value);

        return $user;
    }

    public function test_settings_are_admin_only_atomic_and_affect_future_fee_quotes(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->getJson('/api/v1/admin/reports')->assertForbidden();
        $this->getJson('/api/v1/admin/audit-logs')->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->getJson('/api/v1/admin/settings')->assertJsonPath('data.0.value', '6000000');
        $this->patchJson('/api/v1/admin/settings', ['settings' => [
            ['key' => 'club_registration_fee', 'value' => '7000000'],
            ['key' => 'invalid', 'value' => '1'],
        ]])->assertUnprocessable();
        $this->getJson('/api/v1/admin/settings')->assertJsonPath('data.0.value', '6000000');

        $this->patchJson('/api/v1/admin/settings', ['settings' => [
            ['key' => 'club_registration_fee', 'value' => '7000000'],
            ['key' => 'club_renewal_fee', 'value' => '5500000'],
        ]])->assertOk();
        $this->getJson('/api/v1/payments/fees')->assertJsonPath('data.club_registration_kobo', 7000000);
        $club = Club::factory()->create();
        $service = app(PaymentService::class);
        $method = new \ReflectionMethod($service, 'amountKobo');
        $this->assertSame(7000000, $method->invoke($service, PaymentType::ClubRegistration, $club));
        $this->assertSame(5500000, $method->invoke($service, PaymentType::ClubRenewal, $club));
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'settings.updated')->count());
        $this->patchJson('/api/v1/admin/settings', ['settings' => [['key' => 'club_registration_fee', 'value' => '7000000']]])->assertOk();
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'settings.updated')->count());
    }

    public function test_reports_combine_only_completed_payments_and_audit_is_read_only(): void
    {
        Sanctum::actingAs($this->admin());
        $club = Club::factory()->create();
        Payment::factory()->registration()->create(['club_id' => $club->id, 'payable_type' => Club::class, 'payable_id' => $club->id, 'status' => PaymentStatus::Completed, 'amount' => 6000000, 'completed_at' => now()]);
        Payment::factory()->registration()->create(['club_id' => $club->id, 'payable_type' => Club::class, 'payable_id' => $club->id, 'status' => PaymentStatus::Pending, 'amount' => 9000000]);
        Payment::factory()->registration()->create(['club_id' => $club->id, 'payable_type' => Club::class, 'payable_id' => $club->id, 'status' => PaymentStatus::Completed, 'amount' => 1000000, 'completed_at' => now()->subMonths(4)]);
        $tournament = Tournament::create(['name' => 'Test Open', 'slug' => 'test-open', 'venue' => 'Lagos', 'start_date' => today(), 'end_date' => today(), 'registration_opens_at' => now(), 'registration_closes_at' => now(), 'created_by' => auth()->id()]);
        $player = Player::factory()->create();
        TournamentPayment::create(['tournament_id' => $tournament->id, 'player_id' => $player->id, 'slot_key' => 'test', 'amount_kobo' => 250000, 'status' => 'completed', 'completed_at' => now(), 'paystack_reference' => 'TEST-1']);

        $this->getJson('/api/v1/admin/reports?months=3')->assertOk()
            ->assertJsonPath('data.revenue_by_period.club_total', 6000000)
            ->assertJsonPath('data.revenue_by_period.tournament_total', 250000)
            ->assertJsonPath('data.revenue_by_period.total', 6250000)
            ->assertJsonCount(3, 'data.revenue_by_period.points');
        $this->getJson('/api/v1/admin/reports?months=6')->assertOk()->assertJsonPath('data.revenue_by_period.total', 7250000);
        $this->getJson('/api/v1/admin/reports?months=4')->assertUnprocessable();
        $this->getJson('/api/v1/admin/audit-logs?action=payment.confirmed')->assertOk()->assertJsonPath('meta.total', 0);
        $this->patchJson('/api/v1/admin/audit-logs/1', [])->assertNotFound();
        $this->deleteJson('/api/v1/admin/audit-logs/1')->assertNotFound();
    }

    public function test_payment_confirmation_is_logged_once_and_filterable(): void
    {
        Sanctum::actingAs($this->admin());
        $payment = Payment::factory()->pending()->create();
        $payment->update(['status' => PaymentStatus::Completed, 'completed_at' => now()]);
        $payment->update(['certificate_path' => 'receipt.pdf']);
        $this->assertSame(1, DB::table('audit_logs')->where('source_key', 'payment:'.$payment->id.':confirmed')->count());
        $this->getJson('/api/v1/admin/audit-logs?action=payment.confirmed&per_page=1')->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_approval_and_publish_are_audited_once_with_actor_and_filters(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $club = Club::factory()->pending()->create(['is_existing' => true]);
        app(ClubService::class)->approve($club);
        $article = NewsArticle::factory()->create();
        app(NewsService::class)->publish($article);

        $this->assertSame(1, DB::table('audit_logs')->where('action', 'club.approved')->where('subject_id', $club->id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'news.published')->where('subject_id', $article->id)->count());
        $this->getJson('/api/v1/admin/audit-logs?action=club.approved&actor='.urlencode($admin->name))
            ->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/admin/audit-logs?from=2099-01-01')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_report_breakdown_reconciles_and_exports_include_all_rows_safely(): void
    {
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $club = Club::factory()->create(['name' => '=SUSPICIOUS() Club']);
        Club::factory()->count(21)->create();
        Payment::factory()->registration()->create(['club_id' => $club->id, 'payable_type' => Club::class, 'payable_id' => $club->id, 'status' => PaymentStatus::Completed, 'amount' => 6000000, 'completed_at' => now()]);
        Payment::factory()->create(['club_id' => $club->id, 'type' => PaymentType::PlayerDues, 'status' => PaymentStatus::Completed, 'amount' => 500000, 'completed_at' => now()]);
        $report = $this->getJson('/api/v1/admin/reports?months=3')->assertOk();
        $this->assertSame(6500000, $report->json('data.revenue_by_period.total'));
        $this->assertSame(6500000, array_sum($report->json('data.collections_by_type')));
        $this->assertSame(500000, $report->json('data.collections_by_type.player_dues'));
        $this->assertCount(8, $report->json('data.tiles'));
        $this->assertCount(3, $report->json('data.player_registrations_by_period.points'));

        foreach (['clubs', 'players', 'payments', 'tournament-entries', 'summary'] as $kind) {
            $response = $this->get("/api/v1/admin/reports/exports/{$kind}?months=3")->assertOk();
            $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
            $csv = $response->streamedContent();
            $this->assertStringContainsString('Generated at', $csv);
            $this->assertStringNotContainsString('NIN', $csv);
            if ($kind === 'clubs') {
                $this->assertStringContainsString("'=SUSPICIOUS() Club", $csv);
                $this->assertGreaterThan(20, substr_count($csv, 'Badminton Club'));
            }
        }
        Sanctum::actingAs(User::factory()->create());
        $this->get('/api/v1/admin/reports/exports/clubs')->assertForbidden();
        Sanctum::actingAs($admin);
        $this->get('/api/v1/admin/reports/exports/clubs?months=4')->assertUnprocessable();
    }

    public function test_custom_report_periods_include_entire_lagos_dates_and_match_exports(): void
    {
        Sanctum::actingAs($this->admin());
        $club = Club::factory()->create();
        $day = now('Africa/Lagos')->subMonth()->startOfMonth()->addDays(5);
        Payment::factory()->registration()->create([
            'club_id' => $club->id, 'payable_type' => Club::class, 'payable_id' => $club->id,
            'status' => PaymentStatus::Completed, 'amount' => 123400,
            'completed_at' => $day->copy()->endOfDay()->utc(),
        ]);
        $date = $day->toDateString();
        $query = "from={$date}&to={$date}";
        $this->getJson("/api/v1/admin/reports?{$query}")->assertOk()
            ->assertJsonPath('data.revenue_by_period.total', 123400)
            ->assertJsonCount(1, 'data.revenue_by_period.points');
        $this->assertStringContainsString('123400', $this->get("/api/v1/admin/reports/exports/payments?{$query}")->assertOk()->streamedContent());
        $this->getJson('/api/v1/admin/reports?scope=all')->assertOk()
            ->assertJsonPath('data.revenue_by_period.total', 123400);
        $this->getJson('/api/v1/admin/reports?from='.$date)->assertUnprocessable();
        $this->getJson('/api/v1/admin/reports?from=2026-12-10&to=2026-12-09')->assertUnprocessable();
        $this->getJson('/api/v1/admin/reports?scope=all&months=3')->assertUnprocessable();
    }
}
