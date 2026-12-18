<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Club;

/**
 * Looks a club up by name across the spellings the ABCIN roster uses
 * interchangeably. Shared by PlayerImportService and ClubImportService so
 * both answer "is this club already here?" identically.
 *
 * Two tiers, which is what keeps the loose matching safe:
 *
 *  - A club's OWN normalized name is a strong key. It always wins.
 *  - A looser spelling (town suffix dropped, glued "BC" split off) is a weak
 *    key. It resolves only while exactly one club claims it.
 *
 * So "ANTAU BC KEFFI" finds "ANTAU" whichever order they are imported in,
 * while "TEAM KADUNA" and "TEAM ABUJA" both want the weak key "TEAM", which
 * is therefore ambiguous and matches neither — they stay separate clubs
 * instead of silently collapsing into whichever was imported first.
 */
final class ClubKeyIndex
{
    /** @var array<string, Club> */
    private array $strong = [];

    /** @var array<string, Club|null> null once more than one club claims it */
    private array $weak = [];

    public function add(Club $club, ?string $rawName = null): void
    {
        $name = $rawName ?? $club->name;
        $own = ClubNameNormalizer::normalize($name);

        $this->strong[$own] ??= $club;

        foreach (ClubNameNormalizer::candidateKeys($name) as $alias) {
            if ($alias === $own) {
                continue;
            }

            if (array_key_exists($alias, $this->weak) && $this->weak[$alias]?->id !== $club->id) {
                $this->weak[$alias] = null; // contested — trust neither
            } else {
                $this->weak[$alias] ??= $club;
            }
        }
    }

    public function find(string $rawName): ?Club
    {
        foreach (ClubNameNormalizer::candidateKeys($rawName) as $key) {
            if (isset($this->strong[$key])) {
                return $this->strong[$key];
            }
        }

        foreach (ClubNameNormalizer::candidateKeys($rawName) as $key) {
            if (isset($this->weak[$key])) {
                return $this->weak[$key];
            }
        }

        return null;
    }

    public function isEmpty(): bool
    {
        return $this->strong === [];
    }
}
