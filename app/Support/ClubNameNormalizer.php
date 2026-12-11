<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Shared by PlayerImportService and ClubImportService so "is this club name
 * already in the system" is answered the same way regardless of which
 * import produced it. Upper-cases, strips punctuation, collapses
 * whitespace, then expands the common "BC" abbreviation so "GOMBE BC" and
 * "GOMBE BADMINTON CLUB" land on the same key.
 */
final class ClubNameNormalizer
{
    public static function normalize(string $name): string
    {
        $upper = Str::upper(trim($name));
        $stripped = preg_replace('/[^A-Z0-9\s]/', '', $upper) ?? $upper;
        $collapsed = trim(preg_replace('/\s+/', ' ', $stripped) ?? $stripped);

        return (string) preg_replace('/\bBC\b/', 'BADMINTON CLUB', $collapsed);
    }
}
