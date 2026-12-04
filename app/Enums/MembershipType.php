<?php

declare(strict_types=1);

namespace App\Enums;

enum MembershipType: string
{
    case Primary = 'primary';
    case Secondary = 'secondary';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $type) => $type->value, self::cases());
    }
}
