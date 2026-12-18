<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * File uploads, following the Century house pattern (see artisan-api):
 * files live on the server's own disks, one folder per record
 * (e.g. clubs/{id}/...), and are replaced/deleted together with it.
 *
 *  - PUBLIC_DISK  (storage/app/public, served via `php artisan storage:link`)
 *    for files that are fine to show to anyone — club logos.
 *  - PRIVATE_DISK (storage/app/private, never web-served) for documents —
 *    CAC certificates, officials' ID documents. These are only handed out
 *    as a base64 data URL from an endpoint that checks the policy first.
 */
class FileStorageService
{
    public const PUBLIC_DISK = 'public';

    public const PRIVATE_DISK = 'local';

    public function storePublic(UploadedFile $file, string $directory): string
    {
        return $file->store($directory, self::PUBLIC_DISK);
    }

    public function storePrivate(UploadedFile $file, string $directory): string
    {
        return $file->store($directory, self::PRIVATE_DISK);
    }

    /** For server-generated files (e.g. a dompdf certificate) rather than an upload. */
    public function putPrivate(string $path, string $contents): string
    {
        Storage::disk(self::PRIVATE_DISK)->put($path, $contents);

        return $path;
    }

    public function publicUrl(?string $path): ?string
    {
        return $path === null || $path === '' ? null : Storage::disk(self::PUBLIC_DISK)->url($path);
    }

    /**
     * A private file as a `data:<mime>;base64,...` URL, or null if missing.
     */
    public function privateDataUrl(?string $path): ?string
    {
        if ($path === null || $path === '' || ! Storage::disk(self::PRIVATE_DISK)->exists($path)) {
            return null;
        }

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };

        return 'data:'.$mime.';base64,'.base64_encode((string) Storage::disk(self::PRIVATE_DISK)->get($path));
    }

    /**
     * A private file streamed as a real binary response (inline, so the
     * browser renders it rather than forcing a download) instead of a
     * base64 `data:` URL. Several browsers — Safari in particular — refuse
     * or silently fail a top-level `window.open()` navigation to a `data:`
     * URI, and base64's ~33% size inflation makes that worse for a
     * multi-page PDF with an embedded logo. Returns null if the file is
     * missing so the controller can 404 the same way privateDataUrl() did.
     */
    public function privateStreamResponse(?string $path, string $downloadName): ?StreamedResponse
    {
        if ($path === null || $path === '' || ! Storage::disk(self::PRIVATE_DISK)->exists($path)) {
            return null;
        }

        return Storage::disk(self::PRIVATE_DISK)->response($path, $downloadName, [], 'inline');
    }

    public function deletePublic(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::PUBLIC_DISK)->delete($path);
        }
    }

    /** A whole folder, e.g. one advert's uploads once it is deleted. */
    public function deletePublicDirectory(string $directory): void
    {
        Storage::disk(self::PUBLIC_DISK)->deleteDirectory($directory);
    }

    public function deletePrivate(?string $path): void
    {
        if ($path !== null && $path !== '') {
            Storage::disk(self::PRIVATE_DISK)->delete($path);
        }
    }
}
