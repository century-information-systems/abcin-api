<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Club;
use App\Models\Membership;
use App\Models\Player;
use App\Services\PlayerImportService;
use App\Support\ImportHeader;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Reproduces the live incident and proves the repair.
 *
 * The old reader looked up `primary_club`/`phone` against a header spelled
 * "Primary Club"/"Phone No", so an upload created players carrying nothing
 * but a name and a category — no club, no membership, no phone, and
 * therefore no login either. This covers re-running the corrected import
 * over that wreckage.
 */
class RosterRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const SHEET = [
        ['S/N', 'Name', 'Primary Club', 'Secondary Club', 'Phone No', 'Category'],
        ['1', 'ABBA LALA', 'NUJ DAMATURU', '', '07033388190', 'Active'],
        ['2', 'MOHAMMED UMAR', 'FOMBINA BC', 'CITYGATE', '08065669050', 'Veteran'],
        ['3', 'MOHAMMED UMAR', 'FOMBINA', 'ZAU BC', '09074805388', 'Active'],
        ['4', 'AMINA YUSUF', 'CITY GATE BC', '', '08011112222', 'Active'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Mail::fake();
    }

    public function test_re_importing_repairs_players_the_old_reader_left_bare(): void
    {
        // The wreckage: name and category only, exactly as live now looks.
        foreach (['ABBA LALA', 'MOHAMMED UMAR', 'AMINA YUSUF'] as $name) {
            Player::create(['name' => $name, 'phone' => null, 'category' => 'active', 'status' => 'pending']);
        }
        $this->assertSame(0, Membership::count());
        $this->assertSame(0, Club::count());

        $report = app(PlayerImportService::class)->importRows($this->rows());

        // The three bare players are repaired rather than duplicated; only the
        // second MOHAMMED UMAR is genuinely new.
        $this->assertSame(4, Player::count(), 'Existing players must be matched, not duplicated.');
        $this->assertSame(3, $report['matched']);
        $this->assertSame(1, $report['created']);

        $abba = Player::where('name', 'ABBA LALA')->first();
        // The importer stores the local form on purpose: an imported
        // player's initial password is their own number as they would type
        // it, and AuthService::login matches both forms.
        $this->assertSame('07033388190', $abba->phone, 'The dropped phone must be backfilled.');
        $this->assertNotNull($abba->user_id, 'A phone means a login can finally be created.');
        $this->assertSame(['NUJ DAMATURU'], $abba->memberships->pluck('club.name')->all());
    }

    /** Two different people sharing a name must not collapse into one. */
    public function test_players_with_the_same_name_stay_separate(): void
    {
        Player::create(['name' => 'MOHAMMED UMAR', 'phone' => null, 'category' => 'active', 'status' => 'pending']);

        app(PlayerImportService::class)->importRows($this->rows());

        $umars = Player::where('name', 'MOHAMMED UMAR')->get();
        $this->assertCount(2, $umars);
        $this->assertEqualsCanonicalizing(
            ['08065669050', '09074805388'],
            $umars->pluck('phone')->all(),
        );
    }

    /** The whole point: the club columns are read at all. */
    public function test_the_club_columns_are_read_and_variants_collapse(): void
    {
        app(PlayerImportService::class)->importRows($this->rows());

        // CITYGATE and CITY GATE BC are one club; FOMBINA BC and FOMBINA another.
        $this->assertSame(4, Club::count(), 'NUJ DAMATURU, FOMBINA, CITYGATE, ZAU — four clubs, not six.');
        $this->assertSame(1, Club::where('name', 'like', '%GATE%')->count());
        $this->assertSame(1, Club::where('name', 'like', 'FOMBINA%')->count());
    }

    /**
     * @return list<array{name: string, primary_club: string, secondary_club: string, phone: string, category: string}>
     */
    private function rows(): array
    {
        $mapped = ImportHeader::map(self::SHEET[0]);

        return array_map(function (array $line) use ($mapped) {
            $row = ImportHeader::combine($mapped, $line);

            return [
                'name' => $row['name'] ?? '',
                'primary_club' => $row['primary_club'] ?? '',
                'secondary_club' => $row['secondary_club'] ?? '',
                'phone' => $row['phone'] ?? '',
                'category' => $row['category'] ?? '',
            ];
        }, array_slice(self::SHEET, 1));
    }
}
