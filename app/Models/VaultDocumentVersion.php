<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VaultDocumentVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'vault_document_id',
        'version_number',
        'is_current',
        'version_status',
        'transaction_date',
        'document_name',
        'purchase_from',
        'issue_date',
        'expiry_date',
        'is_lifetime',
        'payment_mode',
        'remarks',
        'file_path',
        'file_original_name',
        'file_mime',
        'file_size',
        'file_checksum',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'is_current' => 'boolean',
            'transaction_date' => 'date',
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'is_lifetime' => 'boolean',
            'file_size' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(VaultDocument::class, 'vault_document_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function files(): HasMany
    {
        return $this->hasMany(VaultDocumentFile::class, 'vault_document_version_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Returns normalized attachment descriptors for this version, with seamless fallback
     * for pre-migration versions that only have the primary file_path column populated.
     *
     * @return array<int, array{id:?int,original_name:string,mime:?string,size:?int,size_kb:?float,is_image:bool,preview_url:string,download_url:string}>
     */
    public function resolvedFileEntries(string $basePath): array
    {
        if ($this->relationLoaded('files') && $this->files->isNotEmpty()) {
            return $this->files->map(function (VaultDocumentFile $f) use ($basePath) {
                return [
                    'id' => $f->id,
                    'original_name' => $f->file_original_name ?: basename((string) $f->file_path),
                    'mime' => $f->file_mime,
                    'size' => $f->file_size,
                    'size_kb' => $f->file_size ? round($f->file_size / 1024, 1) : null,
                    'is_image' => $f->file_mime !== null && str_starts_with($f->file_mime, 'image/'),
                    'preview_url' => url($basePath . '/file/' . $f->id . '?preview=1'),
                    'download_url' => url($basePath . '/file/' . $f->id . '?download=1'),
                ];
            })->values()->all();
        }

        if (! empty($this->file_path)) {
            return [[
                'id' => null,
                'original_name' => $this->file_original_name ?: $this->document_name ?: basename((string) $this->file_path),
                'mime' => $this->file_mime,
                'size' => $this->file_size,
                'size_kb' => $this->file_size ? round($this->file_size / 1024, 1) : null,
                'is_image' => $this->file_mime !== null && str_starts_with($this->file_mime, 'image/'),
                'preview_url' => url($basePath . '/version/' . $this->id . '/file?preview=1'),
                'download_url' => url($basePath . '/version/' . $this->id . '/file?download=1'),
            ]];
        }

        return [];
    }

    public function isHistoryExpired(): bool
    {
        if ($this->version_status === 'RENEWED') {
            return true;
        }
        if ($this->is_lifetime || ! $this->expiry_date) {
            return false;
        }

        $today = VaultDocument::todayIst();
        $expiry = Carbon::parse($this->expiry_date->format('Y-m-d'), 'Asia/Kolkata')->startOfDay();

        return $expiry->lt($today);
    }

    public function historyBadgeLabel(): string
    {
        if ($this->version_status === 'RENEWED') {
            return 'Expired / Renewed';
        }
        if ($this->isHistoryExpired()) {
            return 'Expired';
        }

        return 'Archived';
    }

    public function getComputedStatusAttribute(): string
    {
        if (! $this->is_current) {
            return $this->version_status === 'RENEWED' ? 'Previous Policy' : 'Previous Version';
        }
        if ($this->relationLoaded('document') && $this->document?->is_stopped) {
            return 'Stopped';
        }
        if ($this->is_lifetime || ! $this->expiry_date) {
            return 'Permanent';
        }

        $today = VaultDocument::todayIst();
        $expiry = Carbon::parse($this->expiry_date->format('Y-m-d'), 'Asia/Kolkata')->startOfDay();
        $days = (int) $today->diffInDays($expiry, false);

        if ($days < 0) {
            return 'Expired';
        }
        if ($days <= VaultDocument::EXPIRING_SOON_DAYS) {
            return 'Expiring Soon';
        }

        return 'Active';
    }
}
