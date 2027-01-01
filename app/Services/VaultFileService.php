<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VaultFileService
{
    private const UPLOAD_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    private const UPLOAD_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private const STREAM_MIMES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private const MAX_BYTES = 15728640; // 15 MB

    /**
     * Validate extension, size (<= 15 MB), MIME, and raw magic bytes; compute SHA-256 checksum; store privately.
     *
     * @return array{path:string,original_name:string,mime:string,size:int,checksum:string}
     */
    public function store(UploadedFile $file, string $fieldKey = 'document_file'): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $fieldKey => ['The uploaded file could not be processed. Please try again.'],
            ]);
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages([
                $fieldKey => ['Each document or media file must not exceed 15 MB.'],
            ]);
        }

        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ext, self::UPLOAD_EXTENSIONS, true)) {
            throw ValidationException::withMessages([
                $fieldKey => ['Only PDF, JPG, JPEG, PNG, and WEBP files are allowed (max 15 MB each).'],
            ]);
        }

        $realPath = $file->getRealPath();
        $detected = $this->detectMagicType($realPath);
        if ($detected === null) {
            throw ValidationException::withMessages([
                $fieldKey => ['File contents do not match a valid PDF, JPG, PNG, or WEBP document.'],
            ]);
        }

        [$verifiedMime, $canonicalExt] = $detected;
        if (! in_array($verifiedMime, self::UPLOAD_MIMES, true)) {
            throw ValidationException::withMessages([
                $fieldKey => ['Only PDF, JPG, JPEG, PNG, and WEBP file formats are permitted.'],
            ]);
        }

        $expectedMime = match ($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'image/jpeg',
        };
        if ($verifiedMime !== $expectedMime) {
            throw ValidationException::withMessages([
                $fieldKey => ['File extension does not match its actual file content.'],
            ]);
        }

        $checksum = hash_file('sha256', $realPath);
        if ($checksum === false) {
            throw ValidationException::withMessages([
                $fieldKey => ['Unable to compute file integrity checksum.'],
            ]);
        }

        $folder = 'vault_documents/' . now('Asia/Kolkata')->format('Y/m');
        $uuidName = (string) Str::uuid() . '.' . $canonicalExt;
        $relativePath = $folder . '/' . $uuidName;

        $stream = fopen($realPath, 'rb');
        if ($stream === false) {
            throw ValidationException::withMessages([
                $fieldKey => ['Unable to read uploaded file safely.'],
            ]);
        }

        try {
            Storage::disk('local')->put($relativePath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        $safeOriginal = $this->sanitizeDisplayFilename($file->getClientOriginalName(), $canonicalExt);

        return [
            'path' => $relativePath,
            'original_name' => $safeOriginal,
            'mime' => $verifiedMime,
            'size' => $size,
            'checksum' => $checksum,
        ];
    }

    /**
     * Atomically validate and store multiple files; cleans up any already-stored files if a later file fails.
     *
     * @param  array<int, array{file:UploadedFile, field:string}>  $entries
     * @return array<int, array{path:string,original_name:string,mime:string,size:int,checksum:string}>
     */
    public function storeBatch(array $entries): array
    {
        $stored = [];
        try {
            foreach ($entries as $entry) {
                $stored[] = $this->store($entry['file'], $entry['field']);
            }
        } catch (\Throwable $e) {
            $this->deleteBatch($stored);
            throw $e;
        }

        return $stored;
    }

    /**
     * @param  array<int, array{path?:string}>  $storedMetas
     */
    public function deleteBatch(array $storedMetas): void
    {
        foreach ($storedMetas as $meta) {
            if (! empty($meta['path'])) {
                $this->deleteIfUnused($meta['path']);
            }
        }
    }

    /**
     * Stream a privately stored vault document safely (blocks traversal, verifies optional SHA-256).
     */
    public function stream(
        ?string $relativePath,
        ?string $displayName,
        ?string $mime,
        bool $download = false,
        ?string $expectedChecksum = null
    ): StreamedResponse {
        if (! $relativePath || ! $this->isSafeVaultPath($relativePath)) {
            abort(404, 'Document file not found.');
        }

        if (! Storage::disk('local')->exists($relativePath)) {
            abort(404, 'Document file is missing from private storage.');
        }

        if ($expectedChecksum) {
            $fullPath = Storage::disk('local')->path($relativePath);
            if (is_file($fullPath)) {
                $actual = hash_file('sha256', $fullPath);
                if ($actual !== false && ! hash_equals(strtolower($expectedChecksum), strtolower($actual))) {
                    abort(500, 'Document integrity verification failed.');
                }
            }
        }

        $resolvedMime = in_array($mime, self::STREAM_MIMES, true)
            ? $mime
            : (Storage::disk('local')->mimeType($relativePath) ?: 'application/octet-stream');

        $ext = pathinfo($relativePath, PATHINFO_EXTENSION) ?: 'pdf';
        $safeName = $this->sanitizeDisplayFilename($displayName ?: ('document.' . $ext), $ext);
        $disposition = $download ? 'attachment' : 'inline';

        return Storage::disk('local')->response($relativePath, $safeName, [
            'Content-Type' => $resolvedMime,
            'Content-Disposition' => $disposition . '; filename="' . addslashes($safeName) . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function deleteIfUnused(?string $relativePath): void
    {
        if ($relativePath && $this->isSafeVaultPath($relativePath) && Storage::disk('local')->exists($relativePath)) {
            Storage::disk('local')->delete($relativePath);
        }
    }

    public function isSafeVaultPath(string $path): bool
    {
        if (str_contains($path, "\0") || str_contains($path, '..') || str_starts_with($path, '/')) {
            return false;
        }

        return str_starts_with($path, 'vault_documents/');
    }

    /**
     * Inspect actual magic bytes to prevent renamed/spoofed file uploads.
     *
     * @return array{0:string,1:string}|null
     */
    protected function detectMagicType(?string $realPath): ?array
    {
        if (! $realPath || ! is_file($realPath) || ! is_readable($realPath)) {
            return null;
        }

        $fh = fopen($realPath, 'rb');
        if ($fh === false) {
            return null;
        }

        $header = fread($fh, 16);
        fclose($fh);

        if ($header === false || strlen($header) < 4) {
            return null;
        }

        // PDF: %PDF-
        if (str_starts_with($header, '%PDF-')) {
            return ['application/pdf', 'pdf'];
        }

        // JPEG: FF D8 FF
        if (str_starts_with($header, "\xFF\xD8\xFF")) {
            return ['image/jpeg', 'jpg'];
        }

        // PNG: 89 50 4E 47 0D 0A 1A 0A
        if (str_starts_with($header, "\x89PNG\r\n\x1A\n")) {
            return ['image/png', 'png'];
        }

        // WEBP: RIFF....WEBP
        if (strlen($header) >= 12 && str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP') {
            return ['image/webp', 'webp'];
        }

        return null;
    }

    protected function sanitizeDisplayFilename(string $rawName, string $fallbackExt): string
    {
        $base = basename(str_replace(['\\', '/'], '/', $rawName));
        $clean = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $base) ?: ('document.' . $fallbackExt);
        $clean = trim($clean, " .\t\n\r\0\x0B");

        if ($clean === '') {
            return 'document.' . $fallbackExt;
        }

        if (! str_contains($clean, '.')) {
            $clean .= '.' . $fallbackExt;
        }

        return Str::limit($clean, 150, '');
    }
}
