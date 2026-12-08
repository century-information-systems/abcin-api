<?php

declare(strict_types=1);

namespace App\Enums;

enum MatchOutcome: string
{
    case Win = 'win';
    case Loss = 'loss';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $outcome) => $outcome->value, self::cases());
    }

    public function opposite(): self
    {
        return $this === self::Win ? self::Loss : self::Win;
    }
}
