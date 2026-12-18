<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Club;
use App\Support\ClubKeyIndex;
use PHPUnit\Framework\TestCase;

/** Matching clubs across spellings without over-merging genuinely different ones. */
class ClubKeyIndexTest extends TestCase
{
    public function test_a_spelling_variant_finds_the_existing_club(): void
    {
        $index = new ClubKeyIndex;
        $index->add($this->club(1, 'CITY GATE BC'));

        foreach (['CITYGATE', 'CITY GATE', 'CITYGATE BC', 'CITY GATE B.C'] as $spelling) {
            $this->assertSame(1, $index->find($spelling)?->id, "'{$spelling}' should match");
        }
    }

    /** Whichever spelling the sheet happens to list first. */
    public function test_a_town_suffix_matches_in_either_import_order(): void
    {
        $townFirst = new ClubKeyIndex;
        $townFirst->add($this->club(1, 'ANTAU BC KEFFI'));
        $this->assertSame(1, $townFirst->find('ANTAU BC')?->id);

        $baseFirst = new ClubKeyIndex;
        $baseFirst->add($this->club(2, 'ANTAU BC'));
        $this->assertSame(2, $baseFirst->find('ANTAU BC KEFFI')?->id);
    }

    /**
     * The guard on the town rule. Both of these want the weak key "TEAM";
     * because two clubs claim it, it resolves to neither and they stay
     * separate instead of collapsing into whichever was imported first.
     */
    public function test_two_clubs_in_different_towns_stay_separate(): void
    {
        $index = new ClubKeyIndex;
        $index->add($this->club(1, 'TEAM KADUNA'));
        $index->add($this->club(2, 'TEAM ABUJA'));

        $this->assertSame(1, $index->find('TEAM KADUNA')?->id);
        $this->assertSame(2, $index->find('TEAM ABUJA')?->id);
        $this->assertNull($index->find('TEAM'), 'A contested fallback must match nothing.');
    }

    /** A club's own name always beats another club's loose fallback. */
    public function test_an_exact_name_wins_over_a_fallback(): void
    {
        $index = new ClubKeyIndex;
        $index->add($this->club(1, 'GOLDEN STAR KATSINA'));
        $index->add($this->club(2, 'GOLDEN STAR'));

        $this->assertSame(2, $index->find('GOLDEN STAR BC')?->id);
    }

    public function test_a_glued_acronym_matches_the_unglued_club(): void
    {
        $index = new ClubKeyIndex;
        $index->add($this->club(1, 'MP BC'));

        $this->assertSame(1, $index->find('MPBC')?->id);
    }

    public function test_an_unknown_club_is_not_matched(): void
    {
        $index = new ClubKeyIndex;
        $index->add($this->club(1, 'NOBLE BC'));

        $this->assertNull($index->find('DESERT SHUTTLE BC'));
    }

    private function club(int $id, string $name): Club
    {
        $club = new Club(['name' => $name]);
        $club->id = $id;

        return $club;
    }
}
