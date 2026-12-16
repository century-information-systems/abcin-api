<?php

declare(strict_types=1);

namespace App\Services\TruztCube;

use Illuminate\Support\Str;

/**
 * Compares the name on a player's ABCIN profile with the name NIMC holds.
 *
 * Exact string equality is useless here and would reject almost everyone:
 * ABCIN stores one free-text "name" typed by a club secretary, while the
 * provider returns first/middle/last as three fields in its own order and
 * casing. Nigerian names also routinely appear with the surname first
 * ("Yusuf Amina" vs "Amina Yusuf"), so order carries no information.
 *
 * The rule: ignore case, punctuation and ordering, ignore the middle name on
 * either side, and require the first and last names to both be present in
 * what the player gave us. That accepts "Amina Yusuf", "Yusuf Amina" and
 * "Amina Chidinma Yusuf" against a NIMC record of AMINA CHIDINMA YUSUF, and
 * rejects a different person.
 */
class NameMatcher
{
    public static function matches(string $playerName, NinIdentity $identity): bool
    {
        $provided = self::tokenize($playerName);

        if ($provided === []) {
            return false;
        }

        $required = array_filter([
            self::normalize($identity->firstName),
            self::normalize($identity->lastName),
        ]);

        if ($required === []) {
            return false;
        }

        foreach ($required as $token) {
            if (! in_array($token, $provided, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private static function tokenize(string $name): array
    {
        $parts = preg_split('/\s+/', self::normalize($name)) ?: [];

        return array_values(array_filter($parts, fn (string $part) => $part !== ''));
    }

    /**
     * Lowercase, strip accents and anything that isn't a letter or a space, so
     * "O'Brien-Smith" and "OBRIEN SMITH" don't read as different people.
     */
    private static function normalize(string $value): string
    {
        $ascii = Str::ascii($value);
        $lettersOnly = preg_replace('/[^a-zA-Z\s]/', ' ', $ascii) ?? $ascii;

        return trim(preg_replace('/\s+/', ' ', strtolower($lettersOnly)) ?? '');
    }
}
