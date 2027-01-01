<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class TransactionBill extends Model
{
    protected $fillable = [
        'transaction_id', 'file_path', 'file_type', 'original_name',
        'mime_type', 'file_size', 'sort_order'
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * Get the public URL for this bill file.
     */
    public function getUrlAttribute(): string
    {
        if (empty($this->file_path)) {
            return '';
        }

        if (str_starts_with($this->file_path, 'http://') || str_starts_with($this->file_path, 'https://')) {
            return $this->file_path;
        }

        $clean = ltrim(preg_replace('/^(public[\/\\\\]|storage[\/\\\\])+/i', '', trim($this->file_path)), '/\\');

        try {
            return Storage::disk('public')->url($clean);
        } catch (\Throwable $e) {
            return asset('storage/' . $clean);
        }
    }

    protected static ?array $diskBasenameIndex = null;
    protected static array $diskRelPathIndex = [];
    protected static array $syncedDiskCache = [];
    protected static bool $dbBackupKeyCacheLoaded = false;
    protected static array $dbBackupPathSet = [];

    /**
     * Reset per-request static caches (useful in tests and long-running recovery commands).
     */
    public static function resetBillResolutionCaches(): void
    {
        self::$diskBasenameIndex = null;
        self::$diskRelPathIndex = [];
        self::$syncedDiskCache = [];
        self::$dbBackupKeyCacheLoaded = false;
        self::$dbBackupPathSet = [];
    }

    /**
     * Collect all valid existing filesystem root candidates dynamically (Hostinger/VPS/local safe).
     */
    public static function dynamicServerBaseRoots(): array
    {
        $rawRoots = [
            base_path(),
            dirname(base_path()),
            dirname(base_path(), 2),
            public_path(),
            dirname(public_path()),
            storage_path(),
            dirname(storage_path()),
        ];

        $docRoot = trim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
        if ($docRoot !== '') {
            $rawRoots[] = $docRoot;
            $rawRoots[] = dirname($docRoot);
            $rawRoots[] = dirname($docRoot, 2);
            $rawRoots[] = dirname($docRoot, 3);
        }

        $envHome = trim((string) (getenv('HOME') ?: ($_SERVER['HOME'] ?? '')));
        if ($envHome !== '') {
            $rawRoots[] = $envHome;
        }

        if (function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $pw = @posix_getpwuid(@posix_geteuid());
            if (is_array($pw) && !empty($pw['dir'])) {
                $rawRoots[] = $pw['dir'];
            }
        }

        $rawRoots[] = '/home/u192814865';
        $rawRoots[] = '/home/backup-works';

        $valid = [];
        foreach (array_unique(array_filter($rawRoots)) as $r) {
            $norm = rtrim(str_replace('\\', '/', $r), '/');
            if ($norm !== '' && $norm !== '.' && $norm !== '/') {
                $valid[$norm] = true;
            }
        }

        return array_keys($valid);
    }

    /**
     * Detect validated MIME type and file extension from binary bill payload (images + PDF only).
     */
    public static function detectBillMimeAndExtension(string $binaryData, ?string $declaredMime = null): ?array
    {
        $len = strlen($binaryData);
        if ($len < 10 || $len > 20 * 1024 * 1024) {
            return null;
        }

        $head = substr($binaryData, 0, 1024);
        if (str_contains($head, '%PDF-')) {
            return ['ext' => 'pdf', 'mime' => 'application/pdf', 'type' => 'pdf'];
        }
        if (str_starts_with($binaryData, "\xFF\xD8\xFF")) {
            return ['ext' => 'jpg', 'mime' => 'image/jpeg', 'type' => 'image'];
        }
        if (str_starts_with($binaryData, "\x89PNG\r\n\x1A\n")) {
            return ['ext' => 'png', 'mime' => 'image/png', 'type' => 'image'];
        }
        if (str_starts_with($binaryData, 'RIFF') && substr($binaryData, 8, 4) === 'WEBP') {
            return ['ext' => 'webp', 'mime' => 'image/webp', 'type' => 'image'];
        }
        if (str_starts_with($binaryData, 'GIF87a') || str_starts_with($binaryData, 'GIF89a')) {
            return ['ext' => 'gif', 'mime' => 'image/gif', 'type' => 'image'];
        }
        if (str_starts_with($binaryData, 'BM')) {
            return ['ext' => 'bmp', 'mime' => 'image/bmp', 'type' => 'image'];
        }

        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_buffer($finfo, $binaryData);
                @finfo_close($finfo);
                if ($detected === 'application/pdf') {
                    return ['ext' => 'pdf', 'mime' => 'application/pdf', 'type' => 'pdf'];
                }
                if ($detected && str_starts_with($detected, 'image/') && $detected !== 'image/svg+xml') {
                    $ext = match ($detected) {
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                        'image/gif' => 'gif',
                        'image/bmp' => 'bmp',
                        default => 'jpg',
                    };
                    return ['ext' => $ext, 'mime' => $detected, 'type' => 'image'];
                }
            }
        }

        return null;
    }

    /**
     * Normalize relative bill file path (e.g. bills/123/abc.jpg).
     */
    public static function normalizeRelativePath(?string $filePath): string
    {
        if (empty($filePath)) {
            return '';
        }

        if (str_starts_with($filePath, 'http://') || str_starts_with($filePath, 'https://')) {
            $urlPath = parse_url($filePath, PHP_URL_PATH);
            if ($urlPath) {
                $filePath = $urlPath;
            }
        }

        $clean = preg_replace('/[?#].*$/', '', trim($filePath)) ?? trim($filePath);
        $clean = rawurldecode($clean);
        $clean = ltrim(str_replace('\\', '/', $clean), '/');
        $clean = preg_replace('#^\./+#', '', $clean) ?? $clean;
        $clean = ltrim(preg_replace('/^(public\/|storage\/)+/i', '', $clean), '/');
        // Prevent path traversal segments
        $segments = array_values(array_filter(explode('/', $clean), fn ($s) => $s !== '' && $s !== '.' && $s !== '..'));
        return implode('/', $segments);
    }

    /**
     * Detect whether Laravel Storage::fake('public') is currently active (keeps test artifacts isolated).
     */
    protected static function isTestingFakePublicDisk(): bool
    {
        try {
            $root = str_replace('\\', '/', Storage::disk('public')->path(''));
            return str_contains($root, 'framework/testing/disks');
        } catch (\Throwable $ignored) {
            return false;
        }
    }

    /**
     * Mirror raw bill bytes into primary public storage, deploy-safe bills_vault, and Hostinger _fleet_vault.
     */
    public static function writeBinaryToBillDirectories(string $relativePath, string $rawBytes): int
    {
        $rel = self::normalizeRelativePath($relativePath);
        if ($rel === '' || strlen($rawBytes) < 10) {
            return 0;
        }

        $savedCount = 0;

        // 1. Primary Laravel Storage::disk('public') (supports both real storage/app/public and Storage::fake('public'))
        try {
            if (Storage::disk('public')->put($rel, $rawBytes)) {
                $savedCount++;
            }
        } catch (\Throwable $ignored) {}

        // Keep PHPUnit Storage::fake('public') runs isolated inside storage/framework/testing/
        if (self::isTestingFakePublicDisk()) {
            $testVaultFile = storage_path('framework/testing/bills_vault/' . $rel);
            $dir = dirname($testVaultFile);
            if (!@is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (@is_dir($dir) && @file_put_contents($testVaultFile, $rawBytes) !== false) {
                $savedCount++;
            }
            return $savedCount;
        }

        // 2. Direct physical storage/app/public & deploy-safe storage/app/bills_vault mirrors
        $targetFiles = [
            storage_path('app/public/' . $rel),
            storage_path('app/bills_vault/' . $rel),
        ];

        $normBase = str_replace('\\', '/', base_path());
        if (str_contains($normBase, '/home/')) {
            $parentHome = dirname(base_path());
            $targetFiles[] = $parentHome . '/_fleet_vault/bills_backup/' . $rel;
            $targetFiles[] = '/home/u192814865/_fleet_vault/bills_backup/' . $rel;
        }

        foreach (array_values(array_unique($targetFiles)) as $targetFile) {
            $dir = dirname($targetFile);
            if (!@is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            if (@is_dir($dir)) {
                $bytes = @file_put_contents($targetFile, $rawBytes);
                if ($bytes !== false && $bytes > 0) {
                    @chmod($targetFile, 0644);
                    $savedCount++;
                }
            }
        }

        return $savedCount;
    }

    /**
     * Store or update a bill file backup inside MySQL transaction_bill_backups
     * so SQL dumps preserve uploaded bill images and PDFs.
     */
    public static function storeDbBackup(
        string $filePath,
        string $rawBytes,
        ?int $billId = null,
        ?int $txId = null,
        ?string $mimeType = null
    ): bool {
        if (strlen($rawBytes) < 10) {
            return false;
        }

        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('transaction_bill_backups')) {
                return false;
            }

            $relPath = self::normalizeRelativePath($filePath);
            if ($relPath === '') {
                return false;
            }

            $fileName = basename($relPath);
            $detected = self::detectBillMimeAndExtension($rawBytes, $mimeType);
            $mime = $detected['mime'] ?? ($mimeType ?: 'application/octet-stream');

            TransactionBillBackup::updateOrCreate(
                ['file_path' => $relPath],
                [
                    'transaction_bill_id' => $billId,
                    'transaction_id'      => $txId,
                    'file_name'           => $fileName,
                    'mime_type'           => $mime,
                    'file_base64'         => base64_encode($rawBytes),
                ]
            );

            self::$dbBackupPathSet[strtolower($relPath)] = true;
            return true;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('TransactionBill::storeDbBackup skipped: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Remove a bill backup from MySQL (and vault mirrors) when the bill is explicitly deleted.
     */
    public static function deleteDbBackup(?string $filePath, ?int $billId = null): void
    {
        $relPath = self::normalizeRelativePath($filePath);
        if ($relPath !== '') {
            $vaultCopy = storage_path('app/bills_vault/' . $relPath);
            if (@is_file($vaultCopy)) {
                @unlink($vaultCopy);
            }
            if (str_contains(str_replace('\\', '/', base_path()), '/home/')) {
                $fleetCopy = dirname(base_path()) . '/_fleet_vault/bills_backup/' . $relPath;
                if (@is_file($fleetCopy)) {
                    @unlink($fleetCopy);
                }
            }
        }

        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('transaction_bill_backups')) {
                return;
            }

            $query = TransactionBillBackup::query();
            $hasCondition = false;

            if ($billId) {
                $query->where('transaction_bill_id', $billId);
                $hasCondition = true;
            }
            if ($relPath !== '') {
                if ($hasCondition) {
                    $query->orWhere('file_path', $relPath);
                } else {
                    $query->where('file_path', $relPath);
                    $hasCondition = true;
                }
            }

            if ($hasCondition) {
                $query->delete();
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('TransactionBill::deleteDbBackup skipped: ' . $e->getMessage());
        }
    }

    /**
     * Locate a matching MySQL backup record and decode its raw binary payload (for read-only streaming & healing).
     */
    public static function findDbBackupPayload(?string $filePath, ?int $billId = null, ?int $txId = null): ?array
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('transaction_bill_backups')) {
                return null;
            }

            $relPath = self::normalizeRelativePath($filePath);
            $basename = $relPath !== '' ? basename($relPath) : '';

            $backup = null;
            if ($relPath !== '') {
                $backup = TransactionBillBackup::where('file_path', $relPath)->first();
            }
            if (!$backup && $billId) {
                $backup = TransactionBillBackup::where('transaction_bill_id', $billId)->first();
            }
            if (!$backup && $basename !== '' && $basename !== '.' && $basename !== '..') {
                $backup = TransactionBillBackup::where('file_name', $basename)->first();
                if (!$backup) {
                    $backup = TransactionBillBackup::whereRaw('LOWER(file_name) = ?', [strtolower($basename)])->first();
                }
            }
            if (!$backup && $txId && $basename !== '' && $basename !== '.' && $basename !== '..') {
                $backup = TransactionBillBackup::where('transaction_id', $txId)
                    ->whereRaw('LOWER(file_name) = ?', [strtolower($basename)])
                    ->first();
            }

            if (!$backup || empty($backup->file_base64)) {
                return null;
            }

            $rawBytes = base64_decode($backup->file_base64, true);
            if ($rawBytes === false || strlen($rawBytes) < 10) {
                return null;
            }

            $detected = self::detectBillMimeAndExtension($rawBytes, $backup->mime_type);
            $mime = $detected['mime'] ?? ($backup->mime_type ?: 'application/octet-stream');

            return [
                'backup'    => $backup,
                'bytes'     => $rawBytes,
                'mime'      => $mime,
                'file_name' => $backup->file_name ?: ($basename ?: ('bill_' . ($billId ?: $backup->id))),
                'rel_path'  => $relPath !== '' ? $relPath : self::normalizeRelativePath($backup->file_path),
            ];
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('TransactionBill::findDbBackupPayload failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Self-heal a missing bill file onto disk (and vault mirrors) from MySQL transaction_bill_backups.
     */
    public static function selfHealFromDb(?string $filePath, ?int $billId = null, ?int $txId = null): ?string
    {
        $payload = self::findDbBackupPayload($filePath, $billId, $txId);
        if (!$payload || empty($payload['rel_path'])) {
            return null;
        }

        $targetRel = $payload['rel_path'];
        $rawBytes = $payload['bytes'];

        if (self::writeBinaryToBillDirectories($targetRel, $rawBytes) > 0) {
            self::$diskBasenameIndex = null;
            self::$diskRelPathIndex = [];
            try {
                $diskPath = Storage::disk('public')->path($targetRel);
                if (@is_file($diskPath) && @filesize($diskPath) > 0) {
                    return realpath($diskPath) ?: $diskPath;
                }
            } catch (\Throwable $ignored) {}

            $directPath = storage_path('app/public/' . $targetRel);
            if (@is_file($directPath) && @filesize($directPath) > 0) {
                return realpath($directPath) ?: $directPath;
            }

            $vaultPath = storage_path('app/bills_vault/' . $targetRel);
            if (@is_file($vaultPath) && @filesize($vaultPath) > 0) {
                return realpath($vaultPath) ?: $vaultPath;
            }
        }

        return null;
    }

    /**
     * Build a fast cached index of bill files across server storage, vault, web roots, and Hostinger backup folders.
     */
    public static function lookupBasenameInBillDirectories(string $relativePath, ?int $txId = null, array $extraRoots = []): ?string
    {
        $rel = self::normalizeRelativePath($relativePath);
        $basename = $rel !== '' ? basename($rel) : '';
        if ($basename === '' || $basename === '.' || $basename === '..') {
            return null;
        }

        if (self::$diskBasenameIndex === null || !empty($extraRoots)) {
            $scanDirs = array_merge([
                storage_path('app/public/bills'),
                storage_path('app/bills_vault'),
                storage_path('app/bills_vault/bills'),
                public_path('storage/bills'),
                public_path('bills'),
            ], $extraRoots);

            foreach (self::dynamicServerBaseRoots() as $root) {
                $scanDirs[] = $root . '/bills';
                $scanDirs[] = $root . '/storage/bills';
                $scanDirs[] = $root . '/storage/app/public/bills';
                $scanDirs[] = $root . '/storage/app/bills_vault';
                $scanDirs[] = $root . '/public/storage/bills';
                $scanDirs[] = $root . '/public_html/storage/bills';
                $scanDirs[] = $root . '/public_html/bills';
                $scanDirs[] = $root . '/pentapure/storage/app/public/bills';
                $scanDirs[] = $root . '/pentapure/storage/app/bills_vault';
                $scanDirs[] = $root . '/_fleet_vault/bills_backup';
                $scanDirs[] = $root . '/backups';
                $scanDirs[] = $root . '/backup';
                $scanDirs[] = $root . '/.snapshot';
                $scanDirs[] = $root . '/.trash';

                foreach (@glob($root . '/domains/*/public_html/storage/bills', GLOB_ONLYDIR) ?: [] as $dSub) {
                    $scanDirs[] = $dSub;
                }
                foreach (@glob($root . '/domains/*/public_html/bills', GLOB_ONLYDIR) ?: [] as $dSub) {
                    $scanDirs[] = $dSub;
                }
            }

            $basenameIndex = self::$diskBasenameIndex ?? [];
            $relIndex = self::$diskRelPathIndex;
            $queue = [];
            foreach (array_values(array_unique(array_filter($scanDirs))) as $dir) {
                $normDir = rtrim(str_replace('\\', '/', $dir), '/');
                if ($normDir !== '' && @is_dir($normDir) && @is_readable($normDir)) {
                    $queue[] = [$normDir, 0];
                }
            }

            $visited = [];
            $skipDirs = ['.', '..', 'vendor', 'node_modules', '.git', 'framework', 'logs', 'sessions', 'cache', 'views', 'lr_images', 'lr_vault', 'company_vault'];
            while (!empty($queue)) {
                [$curDir, $depth] = array_shift($queue);
                $realDir = @realpath($curDir) ?: $curDir;
                if (isset($visited[$realDir])) {
                    continue;
                }
                $visited[$realDir] = true;

                $entries = @scandir($curDir);
                if (!is_array($entries)) {
                    continue;
                }
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') {
                        continue;
                    }
                    $full = $curDir . DIRECTORY_SEPARATOR . $entry;
                    if (@is_dir($full)) {
                        if ($depth < 5 && !in_array(strtolower($entry), $skipDirs, true)) {
                            $queue[] = [$full, $depth + 1];
                        }
                        continue;
                    }
                    if (@is_file($full) && @filesize($full) > 0) {
                        $resolvedFull = @realpath($full) ?: $full;
                        $normFull = str_replace('\\', '/', $resolvedFull);
                        $lowerBase = strtolower($entry);
                        if (!isset($basenameIndex[$lowerBase])) {
                            $basenameIndex[$lowerBase] = $resolvedFull;
                        }
                        if (preg_match('#(?:^|/)(bills/[^/]+/[^/]+|bills/[^/]+)$#i', $normFull, $m)) {
                            $relKey = strtolower($m[1]);
                            if (!isset($relIndex[$relKey])) {
                                $relIndex[$relKey] = $resolvedFull;
                            }
                        }
                        $parentName = strtolower(basename(dirname($resolvedFull)));
                        $pairKey = $parentName . '/' . $lowerBase;
                        if (!isset($relIndex[$pairKey])) {
                            $relIndex[$pairKey] = $resolvedFull;
                        }
                    }
                }
            }

            self::$diskBasenameIndex = $basenameIndex;
            self::$diskRelPathIndex = $relIndex;
        }

        $relLower = strtolower($rel);
        if (isset(self::$diskRelPathIndex[$relLower])) {
            return self::$diskRelPathIndex[$relLower];
        }
        if ($txId) {
            $txPair = strtolower($txId . '/' . $basename);
            if (isset(self::$diskRelPathIndex[$txPair])) {
                return self::$diskRelPathIndex[$txPair];
            }
        }
        $baseLower = strtolower($basename);
        if (isset(self::$diskBasenameIndex[$baseLower])) {
            return self::$diskBasenameIndex[$baseLower];
        }

        return null;
    }

    /**
     * Automatically mirror an existing bill disk file into public storage, bills_vault, and MySQL backup if not yet protected.
     */
    public static function ensureBillProtected(
        string $diskPath,
        string $filePath,
        ?int $billId = null,
        ?int $txId = null,
        ?string $mimeType = null
    ): void {
        $rel = self::normalizeRelativePath($filePath);
        if ($rel === '' || !@is_file($diskPath)) {
            return;
        }

        $cacheKey = $diskPath . '|' . ($billId ?? 0);
        if (isset(self::$syncedDiskCache[$cacheKey])) {
            return;
        }
        self::$syncedDiskCache[$cacheKey] = true;

        try {
            $size = @filesize($diskPath);
            if ($size === false || $size < 10 || $size > 20 * 1024 * 1024) {
                return;
            }

            if (!self::$dbBackupKeyCacheLoaded && \Illuminate\Support\Facades\Schema::hasTable('transaction_bill_backups')) {
                self::$dbBackupKeyCacheLoaded = true;
                foreach (TransactionBillBackup::select(['file_path'])->get() as $row) {
                    $lp = strtolower(self::normalizeRelativePath($row->file_path));
                    if ($lp !== '') {
                        self::$dbBackupPathSet[$lp] = true;
                    }
                }
            }

            $lowerRel = strtolower($rel);
            $needsDb = !isset(self::$dbBackupPathSet[$lowerRel]);
            $isFake = self::isTestingFakePublicDisk();
            $primaryCopy = $isFake ? Storage::disk('public')->path($rel) : storage_path('app/public/' . $rel);
            $vaultCopy = $isFake ? storage_path('framework/testing/bills_vault/' . $rel) : storage_path('app/bills_vault/' . $rel);
            $needsDiskMirror = (!@is_file($primaryCopy) || @filesize($primaryCopy) === 0)
                || (!@is_file($vaultCopy) || @filesize($vaultCopy) === 0);

            if ($needsDb || $needsDiskMirror) {
                $rawBytes = @file_get_contents($diskPath);
                if ($rawBytes !== false && strlen($rawBytes) >= 10) {
                    if ($needsDiskMirror) {
                        self::writeBinaryToBillDirectories($rel, $rawBytes);
                    }
                    if ($needsDb) {
                        self::storeDbBackup($rel, $rawBytes, $billId, $txId, $mimeType);
                    }
                }
            }
        } catch (\Throwable $ignored) {}
    }

    /**
     * Locate the file ONLY on physical disk (without DB self-healing).
     */
    public static function findExistingDiskFileOnly(?string $filePath, ?int $txId = null): ?string
    {
        if (empty($filePath)) {
            return null;
        }

        // Direct existing path
        if (@file_exists($filePath) && @is_file($filePath) && @filesize($filePath) > 0) {
            return realpath($filePath) ?: $filePath;
        }

        $withoutPrefix = self::normalizeRelativePath($filePath);
        $clean = ltrim(str_replace('\\', '/', trim((string) (preg_replace('/[?#].*$/', '', $filePath) ?? $filePath))), '/');

        $candidates = [];

        // Check Laravel Storage::disk('public') first (also works cleanly with Storage::fake('public') in tests)
        try {
            if ($withoutPrefix !== '') {
                $candidates[] = Storage::disk('public')->path($withoutPrefix);
            }
            if ($clean !== '') {
                $candidates[] = Storage::disk('public')->path($clean);
            }
            $candidates[] = Storage::disk('public')->path($filePath);
        } catch (\Throwable $ignored) {}

        $docRoot = trim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));

        foreach (array_unique(array_filter([$withoutPrefix, $clean])) as $relCand) {
            $candidates[] = storage_path('app/public/' . $relCand);
            $candidates[] = storage_path('app/bills_vault/' . $relCand);
            $candidates[] = storage_path('app/' . $relCand);
            $candidates[] = public_path('storage/' . $relCand);
            $candidates[] = public_path($relCand);
            $candidates[] = base_path($relCand);
            if ($docRoot !== '') {
                $normDoc = rtrim(str_replace('\\', '/', $docRoot), '/');
                $candidates[] = $normDoc . '/storage/' . $relCand;
                $candidates[] = $normDoc . '/' . $relCand;
            }
            foreach (self::dynamicServerBaseRoots() as $root) {
                $candidates[] = $root . '/storage/app/public/' . $relCand;
                $candidates[] = $root . '/storage/app/bills_vault/' . $relCand;
                $candidates[] = $root . '/public_html/storage/' . $relCand;
                $candidates[] = $root . '/public_html/' . $relCand;
                $candidates[] = $root . '/pentapure/storage/app/public/' . $relCand;
                $candidates[] = $root . '/pentapure/storage/app/bills_vault/' . $relCand;
                $candidates[] = $root . '/domains/pentapureadmin.in/public_html/storage/' . $relCand;
                $candidates[] = $root . '/domains/pentapureadmin.in/public_html/' . $relCand;
                $candidates[] = $root . '/_fleet_vault/bills_backup/' . $relCand;
            }
        }

        // Also check by basename across bill folders
        $basename = basename($withoutPrefix ?: $clean);
        if ($basename && $basename !== '.' && $basename !== '..') {
            $candidates[] = storage_path('app/public/bills/' . $basename);
            $candidates[] = storage_path('app/bills_vault/bills/' . $basename);
            if ($txId) {
                $candidates[] = storage_path("app/public/bills/{$txId}/{$basename}");
                $candidates[] = storage_path("app/bills_vault/bills/{$txId}/{$basename}");
            }
            foreach (self::dynamicServerBaseRoots() as $root) {
                $candidates[] = $root . '/public_html/storage/bills/' . $basename;
                $candidates[] = $root . '/domains/pentapureadmin.in/public_html/storage/bills/' . $basename;
                $candidates[] = $root . '/pentapure/storage/app/public/bills/' . $basename;
                $candidates[] = $root . '/_fleet_vault/bills_backup/bills/' . $basename;
                if ($txId) {
                    $candidates[] = $root . "/public_html/storage/bills/{$txId}/{$basename}";
                    $candidates[] = $root . "/domains/pentapureadmin.in/public_html/storage/bills/{$txId}/{$basename}";
                    $candidates[] = $root . "/pentapure/storage/app/public/bills/{$txId}/{$basename}";
                    $candidates[] = $root . "/_fleet_vault/bills_backup/bills/{$txId}/{$basename}";
                }
            }
        }

        foreach (array_unique(array_filter($candidates)) as $cand) {
            if (@file_exists($cand) && @is_file($cand) && @filesize($cand) > 0) {
                return realpath($cand) ?: $cand;
            }
        }

        if ($withoutPrefix !== '') {
            return self::lookupBasenameInBillDirectories($withoutPrefix, $txId);
        }

        return null;
    }

    /**
     * Locate the file on the physical disk across all possible Laravel storage structures,
     * automatically mirroring to vault/DB and self-healing from MySQL transaction_bill_backups if missing on disk.
     */
    public static function resolveDiskPath(?string $filePath, ?int $billId = null, ?int $txId = null): ?string
    {
        $diskPath = self::findExistingDiskFileOnly($filePath, $txId);
        if ($diskPath) {
            if ($filePath) {
                self::ensureBillProtected($diskPath, $filePath, $billId, $txId);
            }
            return $diskPath;
        }

        return self::selfHealFromDb($filePath, $billId, $txId);
    }

    /**
     * Check whether this bill file is currently resolvable (on disk or inside MySQL backup).
     */
    public function hasAvailableFile(): bool
    {
        if (empty($this->file_path)) {
            return false;
        }
        if (self::resolveDiskPath($this->file_path, $this->id, $this->transaction_id)) {
            return true;
        }
        return self::findDbBackupPayload($this->file_path, $this->id, $this->transaction_id) !== null;
    }

    /**
     * Get the absolute disk path (for FPDI/image embedding in PDF).
     */
    public function getAbsolutePathAttribute(): string
    {
        $resolved = self::resolveDiskPath($this->file_path, $this->id, $this->transaction_id);
        if ($resolved) {
            return $resolved;
        }

        try {
            return Storage::disk('public')->path($this->file_path);
        } catch (\Throwable $e) {
            return storage_path('app/public/' . ltrim($this->file_path, '/\\'));
        }
    }

    /**
     * Whether this is an image file.
     */
    public function isImage(): bool
    {
        if (in_array(strtolower((string)$this->file_type), ['image', 'img', 'photo', 'picture'])) {
            return true;
        }

        $path = $this->absolute_path;
        if (!empty($path) && file_exists($path)) {
            $size = @getimagesize($path);
            if ($size && !empty($size[0]) && !empty($size[1])) {
                return true;
            }
        }

        $ext = strtolower(pathinfo($this->file_path ?? '', PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif', 'svg'])) {
            return true;
        }

        $origExt = strtolower(pathinfo($this->original_name ?? '', PATHINFO_EXTENSION));
        return in_array($origExt, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif', 'svg']);
    }

    /**
     * Whether this is a PDF file.
     */
    public function isPdf(): bool
    {
        if (strtolower((string)$this->file_type) === 'pdf') {
            return true;
        }
        $ext = strtolower(pathinfo($this->file_path ?? '', PATHINFO_EXTENSION));
        return $ext === 'pdf';
    }

    /**
     * Retrieve base64 Data URI for image rendering in DomPDF.
     */
    public function getBase64Attribute(): ?string
    {
        if (!$this->isImage()) {
            return null;
        }

        $abs = $this->absolute_path;
        if (empty($abs) || !file_exists($abs) || !is_file($abs)) {
            return null;
        }

        $data = @file_get_contents($abs);
        if (!$data || strlen($data) === 0) {
            return null;
        }

        $mime = $this->mime_type;
        $size = @getimagesize($abs);
        if ($size && !empty($size['mime'])) {
            $mime = $size['mime'];
        }
        if (empty($mime)) {
            $ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
            $mime = match ($ext) {
                'png' => 'image/png',
                'gif' => 'image/gif',
                'webp' => 'image/webp',
                'bmp' => 'image/bmp',
                'svg' => 'image/svg+xml',
                default => 'image/jpeg',
            };
        }

        // Convert WEBP, BMP, AVIF to standard JPEG using GD for flawless DomPDF rendering
        if (in_array(strtolower($mime), ['image/webp', 'image/avif', 'image/bmp']) && extension_loaded('gd')) {
            $im = @imagecreatefromstring($data);
            if ($im) {
                ob_start();
                imagejpeg($im, null, 90);
                $data = ob_get_clean();
                imagedestroy($im);
                $mime = 'image/jpeg';
            }
        }

        return 'data:' . $mime . ';base64,' . base64_encode($data);
    }
}
