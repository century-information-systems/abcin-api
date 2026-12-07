<?php

declare(strict_types=1);

// Fixed, system-wide club → ABCIN fees only. Player dues are per-club
// (clubs.monthly_dues_kobo) and never configured here.
return [
    'club_registration_kobo' => (int) env('CLUB_REGISTRATION_KOBO', 6000000), // ₦60,000
    'club_renewal_kobo' => (int) env('CLUB_RENEWAL_KOBO', 5000000), // ₦50,000
];
