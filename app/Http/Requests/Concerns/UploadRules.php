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
    /** Club logo: image, max 2 MB. */
    public const LOGO_MAX_KB = 2048;

    /** CAC certificate / ID documents: PDF or image, max 5 MB. */
    public const DOCUMENT_MAX_KB = 5120;

    /**
     * @return list<string>
     */
    public static function logo(): array
    {
        return ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::LOGO_MAX_KB];
    }

    /**
     * @return list<string>
     */
    public static function document(): array
    {
        return ['file', 'mimes:pdf,jpg,jpeg,png', 'max:'.self::DOCUMENT_MAX_KB];
    }
}
