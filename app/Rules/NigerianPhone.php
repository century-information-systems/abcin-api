<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A Nigerian mobile number — `0` + 10 digits (`08012345678`, 11 digits
 * total) or `+234` + 10 digits (`+2348012345678`). Spaces and dashes are
 * stripped before checking, so "0801 234 5678" and "0801-234-5678" both
 * pass; the stored value is always normalized to the `+234` form by
 * {@see static::normalize()}, called from each request's
 * `prepareForValidation()`.
 */
class NigerianPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('The :attribute must be a valid Nigerian phone number.');

            return;
        }

        $digits = preg_replace('/[\s-]/', '', $value);

        $isLocal = (bool) preg_match('/^0\d{10}$/', (string) $digits);
        $isInternational = (bool) preg_match('/^\+234\d{10}$/', (string) $digits);

        if (! $isLocal && ! $isInternational) {
            $length = strlen((string) preg_replace('/\D/', '', (string) $digits));
            $expected = str_starts_with((string) $digits, '+') ? 13 : 11;

            $fail($length < $expected
                ? 'The :attribute is incomplete — a Nigerian number needs 11 digits (or +234 and 10 digits).'
                : 'The :attribute is too long for a Nigerian number — 11 digits (or +234 and 10 digits).');
        }
    }

    /**
     * `08012345678` or `0801 234 5678` → `+2348012345678`. Already-`+234`
     * numbers pass through unchanged (whitespace/dashes stripped only).
     * Call before validation so a stored phone and a login identifier are
     * always compared in the same form.
     */
    public static function normalize(string $value): string
    {
        $digits = preg_replace('/[\s-]/', '', $value) ?? $value;

        if (preg_match('/^0\d{10}$/', $digits)) {
            return '+234'.substr($digits, 1);
        }

        return $digits;
    }

    /**
     * The reverse of normalize() — `+2348012345678` → `08012345678`. Used
     * where a phone doubles as a password (see
     * PlayerImportService::createLoginForImportedPlayer and
     * ClubService::registerExisting): the stored login phone is always the
     * `+234` form, but a person naturally types their own number in the
     * local `0`-prefixed form, so the password must be hashed in that same
     * form or it will never match what they type.
     */
    public static function toLocal(string $value): string
    {
        if (preg_match('/^\+234(\d{10})$/', $value, $matches)) {
            return '0'.$matches[1];
        }

        return $value;
    }
}
