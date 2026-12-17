<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Tournament;
use App\Models\User;
use App\Support\TournamentEventCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Five real, named Nigerian badminton tournaments (not invented), each with
 * a real photo pulled from news coverage of that event — for staging demos
 * where "Development tournament" placeholder banners (see TournamentSeeder)
 * read as too obviously fake. Names, dates and venues are factual as of
 * when this was written; sourced from badmintonafrica.com's events
 * calendar and Nigerian sports press coverage, not fabricated.
 *
 * The photos are real event coverage (a podium, match action, the national
 * team, the federation's own branding) reused across a couple of entries
 * where a given tournament had no distinct photo of its own — genuine
 * promotional flyers for most of these (especially the smaller, regional
 * ones) aren't published anywhere crawlable. Swap these for the real
 * flyers if ABCIN supplies them before this is shown anywhere public.
 */
class DemoTournamentFlyersSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::role(Role::SuperAdmin->value)->first();
        if (! $admin) {
            throw new \RuntimeException('Seed an admin user before demo tournaments.');
        }

        $catalog = TournamentEventCatalog::all();
        $assets = __DIR__.'/assets/tournaments';

        $examples = [
            [
                'slug' => 'lagos-international-badminton-classics-2026',
                'name' => '9th Lagos International Badminton Classics',
                'description' => 'A BWF-sanctioned international challenge hosted by the Lagos State Badminton Association and the Badminton Federation of Nigeria — 166 players from 27 countries competing for a $20,000 prize purse.',
                'state' => 'Lagos', 'venue' => 'NIS Indoor Sports Hall, National Stadium', 'address' => 'National Stadium, Surulere, Lagos',
                'start' => '2026-08-26', 'end' => '2026-08-29', 'opens' => '2026-06-01 09:00:00', 'closes' => '2026-08-10 18:00:00',
                'prize' => 1800000000, 'banner' => 'lagos-classics-podium.jpg',
                'codes' => ['active_men_singles', 'active_women_singles', 'active_mixed_doubles'],
            ],
            [
                'slug' => 'abia-para-badminton-international-2025',
                'name' => '1st Abia Para Badminton International & All-Africa Para Badminton Championships',
                'description' => 'A twin event sanctioned by the BWF and the Badminton Confederation of Africa, hosted by Abia State at the newly refurbished International Conference Centre — over 370 athletes from more than 20 countries.',
                'state' => 'Abia', 'venue' => 'International Conference Centre', 'address' => 'Umuahia, Abia State',
                'start' => '2025-09-30', 'end' => '2025-10-12', 'opens' => '2025-07-01 09:00:00', 'closes' => '2025-09-20 18:00:00',
                'prize' => 0, 'banner' => 'bfn-badminton-federation.jpg',
                'codes' => ['active_men_singles', 'active_women_singles', 'active_mixed_doubles'],
            ],
            [
                'slug' => 'abia-national-open-para-badminton-2025',
                'name' => '5th Abia National Open Para-Badminton Championship',
                'description' => "Abia State's own domestic open, retained by the host state for a fifth straight year — doubles and mixed events across the active and veteran divisions.",
                'state' => 'Abia', 'venue' => 'International Conference Centre', 'address' => 'Umuahia, Abia State',
                'start' => '2025-07-14', 'end' => '2025-07-17', 'opens' => '2025-05-01 09:00:00', 'closes' => '2025-07-05 18:00:00',
                'prize' => 0, 'banner' => 'lagos-classics-action.jpg',
                'codes' => ['active_men_doubles', 'active_women_doubles', 'veteran_mixed_doubles'],
            ],
            [
                'slug' => 'national-sports-festival-2026-badminton',
                'name' => 'National Sports Festival 2026 (Coal City Games) — Badminton',
                'description' => "Badminton and para badminton at Nigeria's biennial multi-state festival, hosted this edition by Enugu State at Nnamdi Azikiwe Stadium.",
                'state' => 'Enugu', 'venue' => 'Nnamdi Azikiwe Stadium', 'address' => 'Enugu',
                'start' => '2026-11-28', 'end' => '2026-12-04', 'opens' => '2026-09-01 09:00:00', 'closes' => '2026-11-15 18:00:00',
                'prize' => 0, 'banner' => 'nigeria-team-trophies.jpg',
                'codes' => ['active_men_singles', 'active_women_singles', 'active_u21_singles'],
            ],
            [
                'slug' => 'lagos-international-badminton-classics-2027',
                'name' => 'Lagos International Badminton Classics 2027',
                'description' => 'The next edition of the annual Lagos International Challenge, as listed on the Badminton Confederation of Africa events calendar.',
                'state' => 'Lagos', 'venue' => 'NIS Indoor Sports Hall, National Stadium', 'address' => 'National Stadium, Surulere, Lagos',
                'start' => '2027-09-01', 'end' => '2027-09-04', 'opens' => '2027-06-15 09:00:00', 'closes' => '2027-08-15 18:00:00',
                'prize' => 2000000000, 'banner' => 'lagos-classics-action.jpg',
                'codes' => ['active_men_doubles', 'active_women_doubles', 'active_mixed_doubles'],
            ],
        ];

        foreach ($examples as $data) {
            $bannerPath = "tournaments/demo/{$data['slug']}.jpg";
            Storage::disk('public')->put($bannerPath, file_get_contents("{$assets}/{$data['banner']}"));

            $tournament = Tournament::updateOrCreate(['slug' => $data['slug']], [
                'name' => $data['name'], 'description' => $data['description'],
                'organiser' => 'ABCIN', 'contact_email' => 'events@abcin.test', 'contact_phone' => '+2348000000000',
                'venue' => $data['venue'], 'address' => $data['address'], 'state' => $data['state'],
                'start_date' => $data['start'], 'end_date' => $data['end'],
                'registration_opens_at' => $data['opens'], 'registration_closes_at' => $data['closes'],
                'banner_path' => $bannerPath, 'status' => 'published', 'fee_model' => 'free',
                'tournament_fee_kobo' => 0, 'max_events_per_player' => 2,
                'prize_pool_kobo' => $data['prize'], 'created_by' => $admin->id,
            ]);

            foreach ($data['codes'] as $code) {
                $tournament->events()->updateOrCreate(['code' => $code], $catalog[$code] + [
                    'format' => str_contains($code, 'mixed') ? 'round_robin' : 'single_elim',
                    'capacity' => 32, 'fee_kobo' => 0,
                ]);
            }
        }
    }
}
