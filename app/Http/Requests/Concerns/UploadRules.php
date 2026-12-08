<?php

declare(strict_types=1);

namespace App\Http\Requests\Concerns;

/**
 * Server-side file validation shared by every upload field, so limits are
 * changed in one place. Failures come back as the standard 422 shape keyed
 * by field name (e.g. errors.logo), which the Angular form maps onto inputs.
 */
final class UploadRules
{
    /** A general-purpose image upload (club logo, news cover image, ...): max 2 MB. */
    public const IMAGE_MAX_KB = 2048;

    /** CAC certificate / ID documents: PDF or image, max 5 MB. */
    public const DOCUMENT_MAX_KB = 5120;

    /** Bulk player import sheets: Excel or CSV, max 5 MB. */
    public const SPREADSHEET_MAX_KB = 5120;

    /**
     * @return list<string>
     */
    public static function image(): array
    {
        return ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::IMAGE_MAX_KB];
    }

    /**
     * @return list<string>
     */
    public static function document(): array
    {
        return ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::DOCUMENT_MAX_KB];
    }

    /**
     * @return list<string>
     */
    public static function spreadsheet(): array
    {
        return ['file', 'mimes:xlsx,xls,csv,txt', 'max:'.self::SPREADSHEET_MAX_KB];
    }
}
