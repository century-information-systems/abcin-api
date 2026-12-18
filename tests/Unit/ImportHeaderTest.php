<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ImportHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The regression this exists for: the importers lowercased the header row and
 * nothing else, then looked up `primary_club`. A real ABCIN roster is headed
 * "Primary Club" and "Phone No", so those lookups returned '' and an
 * 879-player upload created 879 players with no club, no membership and no
 * phone number — and reported success.
 */
class ImportHeaderTest extends TestCase
{
    /** The exact header row of the ABCIN roster. */
    public function test_the_real_roster_header_maps_every_column(): void
    {
        $mapped = ImportHeader::map(['S/N', 'Name', 'Primary Club', 'Secondary Club', 'Phone No', 'Category']);

        $this->assertSame(['', 'name', 'primary_club', 'secondary_club', 'phone', 'category'], $mapped);
    }

    public function test_a_row_is_paired_with_the_mapped_header(): void
    {
        $mapped = ImportHeader::map(['S/N', 'Name', 'Primary Club', 'Secondary Club', 'Phone No', 'Category']);
        $row = ImportHeader::combine($mapped, ['1', 'ABBA LALA', 'NUJ DAMATURU', '', '07033388190', 'Active']);

        $this->assertSame('ABBA LALA', $row['name']);
        $this->assertSame('NUJ DAMATURU', $row['primary_club']);
        $this->assertSame('07033388190', $row['phone']);
        $this->assertSame('Active', $row['category']);
        // S/N is not a field we import; it must not leak in under some key.
        $this->assertArrayNotHasKey('', $row);
        $this->assertCount(5, $row);
    }

    #[DataProvider('headerSpellings')]
    public function test_a_column_is_recognised_however_it_is_written(string $written, string $field): void
    {
        $this->assertSame([$field], ImportHeader::map([$written]));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function headerSpellings(): array
    {
        return [
            'spaced club' => ['Primary Club', 'primary_club'],
            'underscored club' => ['primary_club', 'primary_club'],
            'club alone' => ['Club', 'primary_club'],
            'shouted' => ['PRIMARY CLUB', 'primary_club'],
            'hyphenated' => ['Primary-Club', 'primary_club'],
            'double spaced' => ['Primary  Club', 'primary_club'],
            'trailing space' => ['Primary Club ', 'primary_club'],
            'phone no' => ['Phone No', 'phone'],
            'phone with full stop' => ['Phone No.', 'phone'],
            'phone number' => ['Phone Number', 'phone'],
            'gsm' => ['GSM', 'phone'],
            'mobile' => ['Mobile No', 'phone'],
            'full name' => ['Full Name', 'name'],
            'secondary spaced' => ['Secondary Club', 'secondary_club'],
        ];
    }

    /** An unrecognised column is dropped, not guessed at. */
    public function test_an_unknown_column_is_ignored(): void
    {
        $mapped = ImportHeader::map(['Name', 'Remarks', 'Date Joined']);

        $this->assertSame(['name', '', ''], $mapped);
        $this->assertSame(['name' => 'ADA'], ImportHeader::combine($mapped, ['ADA', 'paid up', '2024']));
    }

    /** A short row must not throw or shift columns. */
    public function test_a_row_shorter_than_the_header_is_padded(): void
    {
        $mapped = ImportHeader::map(['Name', 'Primary Club', 'Phone No']);

        $this->assertSame(
            ['name' => 'ADA', 'primary_club' => '', 'phone' => ''],
            ImportHeader::combine($mapped, ['ADA']),
        );
    }
}
