<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Tournament;
use App\Models\User;
use App\Support\TournamentEventCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Four repeatable development tournaments with local banner assets. */
class TournamentSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::role(Role::SuperAdmin->value)->first();
        if (! $admin) {
            throw new \RuntimeException('Seed an admin user before development tournaments.');
        }

        $catalog = TournamentEventCatalog::all();
        $examples = [
            ['national-open-2027', 'ABCIN National Open 2027', 'Abuja', 'Moshood Abiola National Stadium', 'National Stadium Road, Abuja', '2027-07-18', '2027-07-24', '2027-05-01 09:00:00', '2027-07-01 18:00:00', 1500000000, '#123b55', '#16a34a', ['active_men_singles', 'active_women_singles', 'active_mixed_doubles']],
            ['lagos-junior-open-2027', 'Lagos Junior Open 2027', 'Lagos', 'Teslim Balogun Stadium', 'Surulere, Lagos', '2027-08-02', '2027-08-05', '2027-05-15 09:00:00', '2027-07-20 18:00:00', 500000000, '#163a69', '#f0b429', ['active_u15_singles', 'active_u17_singles', 'active_u21_singles']],
            ['abcin-veterans-masters-2027', 'ABCIN Veterans Masters 2027', 'Oyo', 'Lekan Salami Sports Complex', 'Adamasingba, Ibadan', '2027-09-10', '2027-09-13', '2027-06-01 09:00:00', '2027-08-25 18:00:00', 800000000, '#512c62', '#e4a853', ['veteran_men_doubles_35', 'veteran_women_doubles_40', 'veteran_mixed_doubles']],
            ['port-harcourt-invitational-2027', 'Port Harcourt Invitational 2027', 'Rivers', 'Alfred Diete-Spiff Civic Centre', 'Moscow Road, Port Harcourt', '2027-10-15', '2027-10-19', '2027-07-01 09:00:00', '2027-09-30 18:00:00', 1000000000, '#124d4d', '#ed7957', ['active_men_singles', 'active_women_doubles', 'active_mixed_doubles']],
        ];

        foreach ($examples as [$slug, $name, $state, $venue, $address, $start, $end, $opens, $closes, $prize, $base, $accent, $codes]) {
            $bannerPath = "tournaments/dev/{$slug}.svg";
            $safeName = htmlspecialchars($name, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $safeState = htmlspecialchars($state, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            Storage::disk('public')->put($bannerPath, <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="1600" height="600" viewBox="0 0 1600 600" role="img" aria-label="{$safeName} banner">
<rect width="1600" height="600" fill="{$base}"/><circle cx="1400" cy="90" r="330" fill="{$accent}" opacity=".24"/><circle cx="1300" cy="560" r="280" fill="{$accent}" opacity=".17"/>
<path d="M1080 135l200 100-85 205-200-100z" fill="none" stroke="{$accent}" stroke-width="24" opacity=".7"/><path d="M1275 240l100-110m-180 215l-110 130" stroke="white" stroke-width="18" opacity=".6"/>
<text x="100" y="130" fill="{$accent}" font-family="Arial,sans-serif" font-size="34" font-weight="700" letter-spacing="7">ABCIN TOURNAMENTS</text>
<text x="100" y="285" fill="white" font-family="Arial,sans-serif" font-size="72" font-weight="700">{$safeName}</text>
<text x="100" y="375" fill="white" font-family="Arial,sans-serif" font-size="38">{$safeState}  |  {$start} to {$end}</text>
<rect x="100" y="445" width="300" height="8" fill="{$accent}"/>
</svg>
SVG);

            $tournament = Tournament::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'description' => "Development tournament in {$state} featuring singles and doubles events. Registration requires a verified player with approved club membership.",
                'organiser' => 'ABCIN', 'contact_email' => 'events@abcin.test', 'contact_phone' => '+2348000000000',
                'venue' => $venue, 'address' => $address, 'state' => $state, 'start_date' => $start, 'end_date' => $end,
                'registration_opens_at' => $opens, 'registration_closes_at' => $closes, 'banner_path' => $bannerPath,
                'status' => 'published', 'fee_model' => 'free', 'tournament_fee_kobo' => 0, 'max_events_per_player' => 2,
                'prize_pool_kobo' => $prize, 'created_by' => $admin->id,
            ]);
            foreach ($codes as $code) {
                $tournament->events()->updateOrCreate(['code' => $code], $catalog[$code] + [
                    'format' => str_contains($code, 'mixed') ? 'round_robin' : 'single_elim',
                    'capacity' => 32, 'fee_kobo' => 0,
                ]);
            }
        }
    }
}
