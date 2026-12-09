<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ClubStatus;
use App\Models\Club;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * One-time import of ABCIN's "REGISTERED CLUBS" paper registry (91 names,
 * transcribed from the client's photos, 2026-12-09). Idempotent: skips any
 * name that already matches an existing club (same normalize-and-compare
 * logic as PlayerImportService::resolveClub), so re-running this is safe.
 *
 * Each row becomes an unclaimed, pending club — no user account, no login —
 * exactly like every other club this registry-style import has created.
 * See CR: "clubs need to be able to login, first we need to upload them" —
 * the claim flow (an unclaimed club picked by name at registration) is a
 * separate change, not this seeder.
 */
class Abcin2026ClubRegistryImportSeeder extends Seeder
{
    /** @var list<string> */
    private const NAMES = [
        'Abu Badminton Club, Zaria',
        'Abuja Badminton Club, Abuja',
        'Adamawa Badminton Club',
        'Arewa Badminton Club, Kaduna',
        'Bauchi Multipurpose BC',
        'Bida Sports Club',
        'BUK Community Badminton Club, Kano',
        'Citygate Badminton Club, Abuja',
        'COE Minna Badminton Club',
        'Damaturu Veterans BC',
        'Desert Shuttle Badminton Club, Gashua',
        'Dutsin-Ma Badminton Club',
        'Exclusive Badminton Club, Kaduna',
        'Friendship Badminton Club, Kaduna',
        'Golden Star BC, Katsina',
        'Gamji Badminton Club, Gusau',
        'Gombe Badminton Club',
        'Gwagwalada Badminton Club',
        'IBB Veterans Badminton Club, Minna',
        'Kanem Badminton Club, Maiduguri',
        'Kankia Badminton Club',
        'Kano Badminton Club',
        'Katsina Badminton Club',
        'Kebbi Badminton Club',
        'Keep Fit Badminton Club, Minna',
        'Kubwa Badminton Club, Abuja',
        'Mai Umar Mustapha Aliyu BC, Biu',
        'Malumfashi Badminton Club',
        'Miraj Badminton Club, Nasarawa',
        'NDA Badminton Club, Kaduna',
        'Nguru Badminton Club',
        'NNPC Badminton Club, Kaduna',
        'Noble Badminton Club, Zaria',
        'Sir. Kashim Ibrahim BC, Maiduguri',
        'Sokoto Badminton Club',
        'Ubandawaki BC, Bauchi',
        'Zazzau Badminton Club, Zaria',
        'Zuma Badminton Club, Suleja',
        'Rock City Badminton Club, Jos',
        'Taraba Badminton Club',
        'Makurdi 1930 Badminton Club',
        'Antau Badminton Club, Keffi',
        'Jabi Lake Badminton Club, Abuja',
        'Quarters Badminton Club, G/lada',
        'Lapai Badminton Club',
        'Life Camp Badminton Club',
        'Team Yonnex Nigeria',
        'Kongo Badminton Club, Zaria',
        'Haske Badminton Club, Katsina',
        'Area 11 Badminton Club, Abuja',
        'Argungu Badminton Club',
        'CSDP Badminton Club, Birnin Kebbi',
        'Makama Babba Badminton Club, Bauchi',
        'Spice Badminton Club, Bauchi',
        'Olive Garden Badminton Club, Bauchi',
        'NUJ Badminton Club, Kano',
        'Caliphate Badminton Club, Sokoto',
        'Beijing International BC, Kaduna',
        'Kontagora Badminton Club',
        'Lokoja Club 1901 (Badminton Section)',
        'Mambilla Barracks BC, Abuja',
        'Kwara Stadium Veterans BC, Ilorin',
        'Gwarinpa Badminton Club, Abuja',
        'Tobix Badminton Club, Abuja',
        'Nina Badminton Club, Kubwa, Abuja',
        'Chindit Badminton Club, Zaria',
        'Dutse Ultimate Badminton Club, Jigawa',
        'Katagum Badminton Club',
        'Barrister YB Kirfi Badminton Club',
        'S.A Gym BC, Bauchi',
        'Gwani Mukhtar BC',
        'Kubwa 3 Badminton Club',
        'N.T.I Badminton Club, Kaduna',
        'Kadafur BC, Maiduguri',
        'Govt House BC, Maiduguri',
        'Potiskum Badminton Club',
        'F C E Gombe BC',
        'Agaie Badminton Club',
        'Jarman Wudil BC',
        'KSMC Badminton Club, Kaduna',
        'Sardauna Badminton Club, Gusau',
        'Federal Polytechnic Bauchi BC',
        'Confluence BC, Lokoja',
        'Waziri Badminton Club, Gusau',
        'Shettima Badminton Club',
        'Tin City Badminton Club, Jos',
        "Sa'adatu Rimi BC, Kano",
        'CST Badminton Club, Birnin Kebbi',
        'Kantoma BC, Suleja',
        'Federal University Dutse BC',
        'Police Officers Mess BC, Sokoto',
    ];

    public function run(): void
    {
        $existing = [];
        foreach (Club::all(['id', 'name']) as $club) {
            $existing[$this->normalize($club->name)] = true;
        }

        $created = 0;
        $skipped = 0;

        foreach (self::NAMES as $name) {
            $key = $this->normalize($name);

            if (isset($existing[$key])) {
                $skipped++;

                continue;
            }

            Club::create([
                'name' => $name,
                'address' => 'Not provided',
                'chairman_name' => 'Not provided',
                'registration_date' => now()->toDateString(),
                'status' => ClubStatus::Pending,
                // Already known to ABCIN from the paper registry, not a
                // self-registration — never owes the ₦60,000 registration fee.
                'is_existing' => true,
            ]);

            $existing[$key] = true;
            $created++;
        }

        $this->command?->info("Club registry import: {$created} created, {$skipped} already on file.");
    }

    /** Same normalize-and-compare rule as PlayerImportService::resolveClub(). */
    private function normalize(string $name): string
    {
        $upper = Str::upper(trim($name));
        $stripped = preg_replace('/[^A-Z0-9\s]/', '', $upper) ?? $upper;
        $collapsed = trim(preg_replace('/\s+/', ' ', $stripped) ?? $stripped);

        return (string) preg_replace('/\bBC\b/', 'BADMINTON CLUB', $collapsed);
    }
}
