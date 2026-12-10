<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Nigeria's six geopolitical zones. `clubs.state` is a plain string column
 * (App\Support\NigerianStates) with no zone column of its own — a club's
 * zone is always derived from its state via fromState(), never stored
 * redundantly. Values match the free-text `coordinators.zone` strings
 * already in use (e.g. "South East"), so no data migration was needed when
 * this enum was introduced.
 */
enum Zone: string
{
    case NorthCentral = 'North Central';
    case NorthEast = 'North East';
    case NorthWest = 'North West';
    case SouthEast = 'South East';
    case SouthSouth = 'South South';
    case SouthWest = 'South West';

    private const STATE_MAP = [
        'Abuja Federal Capital Territory' => self::NorthCentral,
        'Benue' => self::NorthCentral,
        'Kogi' => self::NorthCentral,
        'Kwara' => self::NorthCentral,
        'Nasarawa' => self::NorthCentral,
        'Niger' => self::NorthCentral,
        'Plateau' => self::NorthCentral,

        'Adamawa' => self::NorthEast,
        'Bauchi' => self::NorthEast,
        'Borno' => self::NorthEast,
        'Gombe' => self::NorthEast,
        'Taraba' => self::NorthEast,
        'Yobe' => self::NorthEast,

        'Jigawa' => self::NorthWest,
        'Kaduna' => self::NorthWest,
        'Kano' => self::NorthWest,
        'Katsina' => self::NorthWest,
        'Kebbi' => self::NorthWest,
        'Sokoto' => self::NorthWest,
        'Zamfara' => self::NorthWest,

        'Abia' => self::SouthEast,
        'Anambra' => self::SouthEast,
        'Ebonyi' => self::SouthEast,
        'Enugu' => self::SouthEast,
        'Imo' => self::SouthEast,

        'Akwa Ibom' => self::SouthSouth,
        'Bayelsa' => self::SouthSouth,
        'Cross River' => self::SouthSouth,
        'Delta' => self::SouthSouth,
        'Edo' => self::SouthSouth,
        'Rivers' => self::SouthSouth,

        'Ekiti' => self::SouthWest,
        'Lagos' => self::SouthWest,
        'Ogun' => self::SouthWest,
        'Ondo' => self::SouthWest,
        'Osun' => self::SouthWest,
        'Oyo' => self::SouthWest,
    ];

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $zone) => $zone->value, self::cases());
    }

    public static function fromState(?string $state): ?self
    {
        if ($state === null) {
            return null;
        }

        return self::STATE_MAP[$state] ?? null;
    }

    /** @return list<string> every state in this zone */
    public function states(): array
    {
        return array_keys(array_filter(self::STATE_MAP, fn (self $zone) => $zone === $this));
    }
}
