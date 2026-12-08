<?php

declare(strict_types=1);

namespace App\Enums;

enum DuesCadence: string
{
    case Monthly = 'monthly';
    case Quarterly = 'quarterly';
    case Yearly = 'yearly';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $cadence) => $cadence->value, self::cases());
    }

    /** "December 2026", "Q4 2026", or "2026" — the period a dues payment made right now belongs to. */
    public function periodLabel(): string
    {
        $now = now();

        return match ($this) {
            self::Monthly => $now->format('F Y'),
            self::Quarterly => 'Q'.$now->quarter.' '.$now->format('Y'),
            self::Yearly => $now->format('Y'),
        };
    }
}
