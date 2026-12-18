<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ClubNameNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every case here is a real collision from the 879-player ABCIN roster,
 * which spelled ~203 clubs 304 different ways and imported as 274.
 */
class ClubNameNormalizerTest extends TestCase
{
    #[DataProvider('sameClub')]
    public function test_spellings_of_one_club_share_a_key(string $a, string $b): void
    {
        $this->assertSame(
            ClubNameNormalizer::normalize($a),
            ClubNameNormalizer::normalize($b),
            "'{$a}' and '{$b}' should be the same club",
        );
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function sameClub(): array
    {
        return [
            // Punctuation was deleted rather than spaced, so these diverged.
            'dotted vs spaced acronym' => ['M.B.B.C', 'M.B B.C'],
            'dotted vs plain acronym' => ['M.P.B.C', 'MP BC'],
            // \bBC\b never matched the spaced form.
            'spaced suffix' => ['ROCK CITY B C', 'ROCK CITY BC'],
            'slashed suffix' => ['POTISKUM B/C', 'POTISKUM BC'],
            // The suffix is optional in practice.
            'suffix omitted' => ['NOBLE', 'NOBLE BC'],
            'suffix omitted on two words' => ['TEAM PLATEAU', 'TEAM PLATEAU BC'],
            // Internal spacing is not meaningful.
            'internal space' => ['CITY GATE', 'CITYGATE'],
            'internal space with suffix' => ['CITY GATE BC', 'CITYGATE BC'],
            'white line' => ['WHITE LINE BC', 'WHITELINE BC'],
            // The un-abbreviated suffix, and the word on its own.
            'spelled-out suffix' => ['GOMBE BADMINTON CLUB', 'GOMBE BC'],
            'badminton alone' => ['GAMJI BADMINTON', 'GAMJI BC'],
            // Typographic noise.
            'non-breaking space' => ["CONFLUENCE\u{00A0}BC", 'CONFLUENCE BC'],
            'curly apostrophe' => ['SA’ADATU RIMI BC', 'SAADATU RIMI BC'],
            'trailing full stop' => ['AREWA BC.', 'AREWA BC'],
            'double space' => ['TIN  CITY BC', 'TIN CITY BC'],
            'hyphen' => ['MAI-UMAR BC', 'MAI UMAR BC'],
        ];
    }

    public function test_different_clubs_keep_different_keys(): void
    {
        $this->assertNotSame(
            ClubNameNormalizer::normalize('TEAM KADUNA'),
            ClubNameNormalizer::normalize('TEAM PLATEAU'),
        );
    }

    /** A club whose whole name is the suffix must still produce a key. */
    public function test_a_name_that_is_only_the_suffix_still_normalizes(): void
    {
        $this->assertSame('BADMINTONCLUB', ClubNameNormalizer::normalize('Badminton Club'));
        $this->assertNotSame('', ClubNameNormalizer::normalize('BC'));
    }

    public function test_a_town_suffix_is_offered_as_an_alias_not_forced(): void
    {
        $keys = ClubNameNormalizer::candidateKeys('ANTAU BC KEFFI');

        // Its own key first — it only collapses onto ANTAU if ANTAU exists.
        $this->assertSame('ANTAUKEFFI', $keys[0]);
        $this->assertContains('ANTAU', $keys);
    }

    /**
     * A town-stripped key is only ever a *candidate*. "TEAM KADUNA" does
     * offer "TEAM", which is why ClubKeyIndex treats such a key as weak and
     * drops it the moment a second club claims it — see
     * ClubKeyIndexTest::test_two_clubs_in_different_towns_stay_separate().
     */
    public function test_a_town_suffix_is_only_ever_a_candidate(): void
    {
        $this->assertSame(['TEAMKADUNA', 'TEAM'], ClubNameNormalizer::candidateKeys('TEAM KADUNA'));
    }

    public function test_a_glued_acronym_offers_the_unglued_form(): void
    {
        $this->assertSame(['MPBC', 'MP'], ClubNameNormalizer::candidateKeys('MPBC'));
    }

    /** "ABC" must not offer "A". */
    public function test_a_three_letter_acronym_is_left_alone(): void
    {
        $this->assertSame(['ABC'], ClubNameNormalizer::candidateKeys('ABC'));
    }
}
