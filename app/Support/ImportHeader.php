<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Maps a spreadsheet's header row onto the field names the import services
 * use.
 *
 * The importers used to lowercase the header and nothing else, then look up
 * `primary_club`. Real ABCIN rosters are headed "Primary Club" and "Phone
 * No", so those lookups silently returned '' — an 879-player upload created
 * 879 players with no club, no membership and no phone number, and reported
 * success. Everything here exists to stop that failing quietly again.
 */
final class ImportHeader
{
    /**
     * Spellings seen on real rosters, mapped to the canonical field.
     *
     * @var array<string, string>
     */
    private const ALIASES = [
        'name' => 'name',
        'player' => 'name',
        'player_name' => 'name',
        'full_name' => 'name',
        'fullname' => 'name',

        'primary_club' => 'primary_club',
        'club' => 'primary_club',
        'primary' => 'primary_club',
        'main_club' => 'primary_club',

        'secondary_club' => 'secondary_club',
        'secondary' => 'secondary_club',
        'second_club' => 'secondary_club',
        'other_club' => 'secondary_club',

        'phone' => 'phone',
        'phone_no' => 'phone',
        'phone_number' => 'phone',
        'phone_num' => 'phone',
        'mobile' => 'phone',
        'mobile_no' => 'phone',
        'gsm' => 'phone',
        'gsm_no' => 'phone',
        'contact' => 'phone',
        'telephone' => 'phone',

        'category' => 'category',
        'cat' => 'category',
        'grade' => 'category',

        'state' => 'state',
        'address' => 'address',
        'chairman_name' => 'chairman_name',
        'chairman' => 'chairman_name',
    ];

    /**
     * @param  array<int, mixed>  $header  the sheet's first row
     * @return list<string> canonical field name per column, '' where unknown
     */
    public static function map(array $header): array
    {
        return array_map(
            fn ($cell) => self::ALIASES[self::slug((string) $cell)] ?? '',
            array_values($header),
        );
    }

    /**
     * Pairs a data row with the mapped header. Unknown columns (S/N, notes,
     * anything else a secretary added) are dropped rather than colliding.
     *
     * @param  list<string>  $mapped
     * @param  array<int, mixed>  $line
     * @return array<string, string>
     */
    public static function combine(array $mapped, array $line): array
    {
        $row = [];

        foreach ($mapped as $i => $field) {
            if ($field !== '') {
                $row[$field] = trim((string) ($line[$i] ?? ''));
            }
        }

        return $row;
    }

    /** "Phone No." / "PHONE  NO" / "phone-no" all become "phone_no". */
    private static function slug(string $value): string
    {
        $lower = strtolower(trim($value));
        $underscored = preg_replace('/[^a-z0-9]+/', '_', $lower) ?? $lower;

        return trim($underscored, '_');
    }
}
