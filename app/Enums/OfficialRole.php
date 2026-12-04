<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Club officials. Chairman is required (one per club); the rest are optional
 * — confirm the full list against §6 of the Requirements doc.
 */
enum OfficialRole: string
{
    case Chairman = 'chairman';
    case Secretary = 'secretary';
    case Treasurer = 'treasurer';
    case Coach = 'coach';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $role) => $role->value, self::cases());
    }
}
