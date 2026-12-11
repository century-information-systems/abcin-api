<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ClubStatus;
use App\Models\Club;
use App\Support\ClubNameNormalizer;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Club-only bulk import — rows are `name, state, address, chairman_name`.
 * Every row IS a club, so unlike PlayerImportService there's nothing to
 * preview or confirm: a name that matches an existing club (by the same
 * normalizer PlayerImportService uses, so the two importers never disagree
 * on what counts as "the same club") updates it, filling in only the
 * columns the row actually supplied; an unmatched name creates a new
 * pending, unclaimed club — the same shape an admin filling in a club by
 * hand produces.
 */
class ClubImportService
{
    /** @var array<string, Club>|null normalized name => Club, loaded once per run */
    private ?array $existing = null;

    /**
     * @return array{created: int, updated: int, skipped: list<array{row: int, reason: string}>}
     */
    public function importFromFile(string $path): array
    {
        return $this->importRows($this->readRows($path));
    }

    /**
     * @param  list<array{name: string, state: string, address: string, chairman_name: string}>  $rows
     * @return array{created: int, updated: int, skipped: list<array{row: int, reason: string}>}
     */
    public function importRows(array $rows): array
    {
        $this->existing = null;
        $created = 0;
        $updated = 0;
        $skipped = [];

        foreach ($rows as $index => $row) {
            try {
                $name = trim((string) ($row['name'] ?? ''));

                if ($name === '') {
                    throw new \InvalidArgumentException('Missing club name.');
                }

                $club = $this->findExisting($name);

                $state = trim((string) ($row['state'] ?? ''));
                $address = trim((string) ($row['address'] ?? ''));
                $chairman = trim((string) ($row['chairman_name'] ?? ''));

                if ($club) {
                    $club->fill(array_filter([
                        'state' => $state !== '' ? $state : null,
                        'address' => $address !== '' ? $address : null,
                        'chairman_name' => $chairman !== '' ? $chairman : null,
                    ], fn ($value) => $value !== null));
                    $club->save();
                    $updated++;

                    continue;
                }

                $club = Club::create([
                    'name' => $name,
                    'state' => $state !== '' ? $state : null,
                    'address' => $address !== '' ? $address : 'Not provided',
                    'chairman_name' => $chairman !== '' ? $chairman : 'Not provided',
                    'registration_date' => now()->toDateString(),
                    'status' => ClubStatus::Pending,
                    // An admin-imported club is ABCIN's own roster, not a
                    // self-registration — it never owes the ₦60,000 fee.
                    'is_existing' => true,
                ]);

                $this->existing[ClubNameNormalizer::normalize($name)] = $club;
                $created++;
            } catch (\Throwable $e) {
                $skipped[] = ['row' => $index + 1, 'reason' => $e->getMessage()];
            }
        }

        Log::info("Club import: {$created} created, {$updated} updated, ".count($skipped).' skipped.');

        return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped];
    }

    private function findExisting(string $rawName): ?Club
    {
        if ($this->existing === null) {
            $this->existing = [];

            foreach (Club::all() as $club) {
                $this->existing[ClubNameNormalizer::normalize($club->name)] = $club;
            }
        }

        return $this->existing[ClubNameNormalizer::normalize($rawName)] ?? null;
    }

    /**
     * @return list<array{name: string, state: string, address: string, chairman_name: string}>
     */
    private function readRows(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($extension === 'csv') {
            return $this->readCsv($path);
        }

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $data = $sheet->toArray(null, true, true, false);
        $header = array_map(fn ($cell) => strtolower(trim((string) $cell)), array_shift($data) ?? []);

        $rows = [];
        foreach ($data as $line) {
            $row = array_combine($header, array_pad($line, count($header), ''));
            $rows[] = $this->normalizeRow($row);
        }

        return $rows;
    }

    /**
     * @return list<array{name: string, state: string, address: string, chairman_name: string}>
     */
    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        $header = array_map(fn ($h) => strtolower(trim($h)), fgetcsv($handle) ?: []);
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            $row = array_combine($header, array_pad($line, count($header), ''));
            $rows[] = $this->normalizeRow($row);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{name: string, state: string, address: string, chairman_name: string}
     */
    private function normalizeRow(array $row): array
    {
        return [
            'name' => (string) ($row['name'] ?? ''),
            'state' => (string) ($row['state'] ?? ''),
            'address' => (string) ($row['address'] ?? ''),
            'chairman_name' => (string) ($row['chairman_name'] ?? ($row['chairman'] ?? '')),
        ];
    }
}
