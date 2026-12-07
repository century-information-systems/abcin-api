<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentType: string
{
    case ClubRegistration = 'club_registration';
    case ClubRenewal = 'club_renewal';
    case PlayerDues = 'player_dues';
    case EventFee = 'event_fee'; // M10 wires initiation later

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type) => $type->value, self::cases());
    }
}
