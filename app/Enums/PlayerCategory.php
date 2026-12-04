<?php

declare(strict_types=1);

namespace App\Enums;

enum PlayerCategory: string
{
    case Active = 'active';
    case Veteran = 'veteran';
    case Junior = 'junior';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $category) => $category->value, self::cases());
    }
}
