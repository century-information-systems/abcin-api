<?php

declare(strict_types=1);

namespace App\Support;

final class TournamentEventCatalog
{
    /** @return array<string, array{name: string, division: string, gender_rule: string, side_size: int, minimum_age: ?int, maximum_age_exclusive: ?int}> */
    public static function all(): array
    {
        $events = [];
        foreach (['men' => 'Men’s', 'women' => 'Women’s'] as $gender => $label) {
            foreach (['singles' => 1, 'doubles' => 2] as $kind => $size) {
                $events["active_{$gender}_{$kind}"] = self::item("{$label} ".ucfirst($kind), 'active', $gender, $size);
            }
        }
        $events['active_mixed_doubles'] = self::item('Mixed Doubles', 'active', 'mixed', 2);
        foreach ([15, 17, 18, 21] as $age) {
            $events["active_u{$age}_singles"] = self::item("Under {$age} Singles", 'active', 'open', 1, null, $age);
        }
        foreach (['men' => 'Men’s', 'women' => 'Women’s'] as $gender => $label) {
            foreach ([35, 40, 50] as $age) {
                $events["veteran_{$gender}_doubles_{$age}"] = self::item("{$label} Doubles {$age}+", 'veteran', $gender, 2, $age);
            }
        }
        $events['veteran_mixed_doubles'] = self::item('Veteran Mixed Doubles', 'veteran', 'mixed', 2, 35);

        return $events;
    }

    private static function item(string $name, string $division, string $gender, int $size, ?int $min = null, ?int $max = null): array
    {
        return ['name' => $name, 'division' => $division, 'gender_rule' => $gender, 'side_size' => $size, 'minimum_age' => $min, 'maximum_age_exclusive' => $max];
    }
}
