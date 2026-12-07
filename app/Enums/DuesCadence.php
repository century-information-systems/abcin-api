<?php

declare(strict_types=1);

namespace App\Enums;

enum DuesCadence: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $cadence) => $cadence->value, self::cases());
    }
}
