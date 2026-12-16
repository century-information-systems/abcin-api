<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Club;
use App\Models\Coordinator;
use App\Models\Leader;
use App\Models\Membership;
use App\Models\NewsArticle;
use App\Models\Payment;
use App\Models\Player;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Local/dev data only (never run in production — see DatabaseSeeder):
 * one login per admin role plus a few clubs with members.
 * Every demo account's password is "password1".
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $contentManager = null;

        foreach ([
            Role::SuperAdmin, Role::Secretary, Role::ContentManager, Role::FinancialSecretary,
        ] as $role) {
            $user = User::firstOrCreate(
                ['email' => str_replace('_', '', $role->value).'@abcin.test'],
                ['name' => 'Demo '.$role->label(), 'phone' => '+2348000000000', 'password' => 'password1', 'status' => 'active'],
            );
            $user->syncRoles([$role->value]);

            if ($role === Role::ContentManager) {
                $contentManager = $user;
            }
        }

        // Coordinator — a real, zone-scoped login (post-M11), covering South
        // West so it has Lagos Badminton Club (seeded below) to see.
        $coordinatorUser = User::firstOrCreate(
            ['email' => 'coordinator@abcin.test'],
            ['name' => 'Demo Coordinator', 'phone' => '+2348000000001', 'password' => 'password1', 'status' => 'active'],
        );
        $coordinatorUser->syncRoles([Role::Coordinator->value]);
        $coordinator = Coordinator::firstOrCreate(
            ['email' => 'coordinator@abcin.test'],
            ['name' => 'Demo Coordinator', 'role' => 'Zonal Coordinator', 'zone' => 'South West'],
        );
        $coordinator->forceFill(['user_id' => $coordinatorUser->id])->save();

        if (! NewsArticle::exists()) {
            $this->seedStories($contentManager);
            NewsArticle::factory()->create(['author_id' => $contentManager->id]); // one draft, unpublished
        }

        // CR-13 — placeholder leadership content until the client supplies
        // real names, terms and photos; clearly labelled so nobody mistakes
        // it for the genuine article.
        if (! Leader::exists()) {
            Leader::factory()->published()->create(['name' => 'To be announced', 'group' => 'exco', 'position' => 'President', 'sort_order' => 0]);
            Leader::factory()->published()->create(['name' => 'To be announced', 'group' => 'exco', 'position' => 'Vice President', 'sort_order' => 1]);
            Leader::factory()->published()->create(['name' => 'To be announced', 'group' => 'past_chairman', 'position' => 'Chairman', 'term_start' => '2020-01-01', 'term_end' => '2023-12-31']);
            Leader::factory()->published()->create(['name' => 'To be announced', 'group' => 'bot', 'position' => 'Trustee']);
        }

        if (Club::exists()) {
            return;
        }

        $lagos = Club::factory()->create([
            'name' => 'Lagos Badminton Club',
            'state' => 'Lagos',
            'dues_amount_kobo' => 500000, // ₦5,000 — this club's own dues, M7
            'user_id' => User::factory()->create([
                'name' => 'Lagos Badminton Club', 'email' => 'club@abcin.test', 'password' => 'password1', 'status' => 'active',
            ])->assignRole(Role::Club->value)->id,
        ]);
        $members = Membership::factory()->count(6)->for($lagos)->create();
        Membership::factory()->count(2)->pending()->for($lagos)->create();

        // M7 — a paid registration (so Lagos's dashboard isn't stuck behind
        // the registration-fee gate) plus one player's dues paid to it.
        Payment::factory()->registration()->create(['club_id' => $lagos->id, 'payable_type' => Club::class, 'payable_id' => $lagos->id]);
        Payment::factory()->create(['club_id' => $lagos->id, 'payable_type' => Player::class, 'payable_id' => $members->first()->player_id]);

        // Abuja intentionally leaves dues off, to exercise "a club with dues
        // off charges its members nothing" in M7's player-dues flow.
        Club::factory()->create(['name' => 'Abuja Shuttlers Club', 'state' => 'Abuja Federal Capital Territory']);
        Club::factory()->pending()->create(['name' => 'Kano Smashers', 'state' => 'Kano']);
    }

    /**
     * The four stories the public site is designed around, each with the
     * matching photo from the Figma file copied onto the public disk — so a
     * fresh database gives the landing page and /news real covers instead of
     * faker text with no image.
     */
    private function seedStories(User $author): void
    {
        $stories = [
            ['all-stars-mixed-doubles-veterans', 'ALL STARS MIXED DOUBLES VETERANS ABUJA', 'Tournament'],
            ['all-stars-single-final-2025', 'All Stars Singles Final 2025', 'Tournament'],
            ['africa-para-badminton-championship-2025', 'Africa Para Badminton Championship 2025', 'Announcements'],
            ['team-nigeria-beach-badminton', 'Team Nigeria at the Beach Badminton Championship', 'Club News'],
        ];

        foreach ($stories as $index => [$slug, $title, $category]) {
            NewsArticle::factory()->published()->create([
                'author_id' => $author->id,
                'title' => $title,
                'slug' => $slug,
                'category' => $category,
                'cover_image_path' => $this->copyStoryPhoto($slug),
                // Newest first, so "latest stories" has a stable order.
                'published_at' => now()->subDays($index * 7),
            ]);
        }
    }

    /** Copies one seeder asset onto the public disk; null if it is missing. */
    private function copyStoryPhoto(string $slug): ?string
    {
        $source = database_path("seeders/assets/news/{$slug}.jpg");

        if (! is_file($source)) {
            return null;
        }

        $path = "news/{$slug}.jpg";
        Storage::disk('public')->put($path, (string) file_get_contents($source));

        return $path;
    }
}
