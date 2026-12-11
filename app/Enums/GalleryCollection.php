<?php

declare(strict_types=1);

namespace App\Enums;

/** The public gallery's filter tabs (mirrors the web gallery page). */
enum GalleryCollection: string
{
    case Championships = 'championships';
    case International = 'international';
    case Para = 'para';
    case Community = 'community';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $collection) => $collection->value, self::cases());
    }
}
