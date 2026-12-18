<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Shared by PlayerImportService and ClubImportService so "is this club name
 * already in the system" is answered the same way regardless of which import
 * produced it.
 *
 * The ABCIN roster spells the same club many ways — a 879-player sheet
 * carried 304 spellings of roughly 203 clubs. Every rule below exists
 * because of a real collision in that data:
 *
 *   "M.B.B.C" / "M.B B.C" / "MB BC"        punctuation is a gap, not nothing
 *   "ROCK CITY B C" / "ROCK CITY BC"       the suffix is written spaced too
 *   "NOBLE" / "NOBLE BC"                   the suffix is optional in practice
 *   "CITY GATE" / "CITYGATE"               internal spacing is not meaningful
 *   "GAMJI BADMINTON" / "GAMJI BC"         so is the un-abbreviated form
 *   "CONFLUENCE\u{00A0}BC"                 a non-breaking space is still a space
 *
 * The suffix is dropped rather than expanded: clubs are written with it
 * about half the time, so keeping it in the key splits them either way.
 */
final class ClubNameNormalizer
{
    /**
     * Town and city names seen as optional suffixes on a club ("ANTAU BC" /
     * "ANTAU BC KEFFI"). Only ever stripped when the club without the town
     * already exists — see candidateKeys() — so "TEAM KADUNA" is never
     * reduced to "TEAM" and merged with "TEAM PLATEAU".
     */
    private const TOWNS = [
        'ABUJA', 'BAUCHI', 'DAMATURU', 'GOMBE', 'IKEJA', 'JOS', 'KADUNA',
        'KANO', 'KATSINA', 'KEFFI', 'LAGOS', 'YOLA',
    ];

    public static function normalize(string $name): string
    {
        $value = str_replace(["\u{00A0}", "\u{2019}"], [' ', "'"], $name);
        $upper = Str::upper(trim($value));

        // Punctuation becomes a gap rather than being deleted. Deleting it
        // turned "M.B.B.C" into "MBBC" while "M.B B.C" became "MB BC" — the
        // same club, two keys, and they could never meet again.
        $spaced = preg_replace('/[^A-Z0-9]+/', ' ', $upper) ?? $upper;
        $collapsed = trim(preg_replace('/\s+/', ' ', $spaced) ?? $spaced);

        $withoutSuffix = trim((string) preg_replace(
            '/\b(BADMINTON CLUB|BADMINTON|B C|BC)\b/',
            ' ',
            $collapsed,
        ));

        // Spacing inside the name carries no meaning either: a club is
        // written "CITY GATE" and "CITYGATE" by different secretaries.
        $key = (string) preg_replace('/\s+/', '', $withoutSuffix);

        // A club genuinely called "Badminton Club" would normalize to
        // nothing; fall back to the name with its suffix intact.
        return $key !== '' ? $key : (string) preg_replace('/\s+/', '', $collapsed);
    }

    /**
     * The keys to try, in order, when looking a club up among those that
     * already exist. Each fallback merges a spelling the roster uses
     * interchangeably, but only ever onto a club that is already there —
     * which is what keeps the town rule from over-merging.
     *
     * @return list<string>
     */
    public static function candidateKeys(string $name): array
    {
        $key = self::normalize($name);
        $keys = [$key];

        // "ANTAU KEFFI" -> "ANTAU", but only if plain ANTAU exists.
        foreach (self::TOWNS as $town) {
            if (str_ends_with($key, $town) && strlen($key) > strlen($town)) {
                $keys[] = substr($key, 0, -strlen($town));
                break;
            }
        }

        // "MPBC" -> "MP": the suffix glued onto an acronym, which no word
        // boundary can find. Only when the un-glued club already exists, so
        // "ABC" is not quietly reduced to "A".
        foreach ($keys as $candidate) {
            // > 3 so a three-letter acronym keeps its tail: "ABC" must not
            // offer "A" as an alias and collide with an unrelated club.
            if (strlen($candidate) > 3 && str_ends_with($candidate, 'BC')) {
                $keys[] = substr($candidate, 0, -2);
            }
        }

        return array_values(array_unique($keys));
    }
}
