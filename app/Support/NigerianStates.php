<?php

declare(strict_types=1);

namespace App\Support;

// Same 37-entry list (36 states + FCT) used by the Artisan project's
// GeoController::states() — ABCIN only needs the names, not a full
// states/LGAs model, since `clubs.state` is a plain string column.
class NigerianStates
{
    public const ALL = [
        'Abia', 'Abuja Federal Capital Territory', 'Adamawa', 'Akwa Ibom', 'Anambra',
        'Bauchi', 'Bayelsa', 'Benue', 'Borno', 'Cross River', 'Delta', 'Ebonyi', 'Edo',
        'Ekiti', 'Enugu', 'Gombe', 'Imo', 'Jigawa', 'Kaduna', 'Kano', 'Katsina', 'Kebbi',
        'Kogi', 'Kwara', 'Lagos', 'Nasarawa', 'Niger', 'Ogun', 'Ondo', 'Osun', 'Oyo',
        'Plateau', 'Rivers', 'Sokoto', 'Taraba', 'Yobe', 'Zamfara',
    ];
}
