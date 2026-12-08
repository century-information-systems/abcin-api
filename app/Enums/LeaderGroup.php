<?php

declare(strict_types=1);

namespace App\Enums;

/** CR-13 — the three sections of ABCIN's public leadership page. */
enum LeaderGroup: string
{
    case Exco = 'exco';
    case PastChairman = 'past_chairman';
    case Bot = 'bot';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $group) => $group->value, self::cases());
    }
}
