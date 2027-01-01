<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class VaultDocument extends Model
{
    use HasFactory, SoftDeletes;

    public const EXPIRING_SOON_DAYS = 15;

    public const STATUS_ACTIVE = 'ACTIVE';
    public const STATUS_RENEWAL_IN_PROGRESS = 'RENEWAL_IN_PROGRESS';
    public const STATUS_STOPPED = 'STOPPED';
    public const STATUS_ARCHIVED = 'ARCHIVED';

    public const URGENCY_EXPIRED = 'EXPIRED';
    public const URGENCY_CRITICAL = 'CRITICAL';
    public const URGENCY_EXPIRING_SOON = 'EXPIRING_SOON';
    public const URGENCY_VALID = 'VALID';
    public const URGENCY_LIFETIME = 'LIFETIME';
    public const URGENCY_STOPPED = 'STOPPED';
    public const URGENCY_ARCHIVED = 'ARCHIVED';

    public const VAULT_CERTIFICATES = 'certificates-licenses';
    public const VAULT_INSURANCE = 'insurance';
    public const VAULT_OTHER = 'other-documents';

    public const PAYMENT_MODES = [
        'Bank',
        'Cash',
        'G Pay',
        'Paid by Consultant',
        'N/A (No Payment)',
    ];

    protected $fillable = [
        'vault_category_id',
        'title',
        'document_number',
        'purchase_from',
        'issuing_authority',
        'holder_or_department',
        'transaction_date',
        'issue_date',
        'expiry_date',
        'is_lifetime',
        'reminder_days_before',
        'status',
        'stopped_at',
        'stopped_reason',
        'stopped_by',
        'current_version',
        'renewal_fee',
        'payment_mode',
        'contact_person',
        'contact_phone',
        'notes',
        'file_path',
        'file_original_name',
        'file_mime',
        'file_size',
        'file_checksum',
        'last_reminded_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'issue_date' => 'date',
            'expiry_date' => 'date',
            'is_lifetime' => 'boolean',
            'reminder_days_before' => 'integer',
            'current_version' => 'integer',
            'renewal_fee' => 'decimal:2',
            'file_size' => 'integer',
            'last_reminded_at' => 'datetime',
            'stopped_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VaultCategory::class, 'vault_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function stoppedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(VaultDocumentVersion::class, 'vault_document_id')
            ->orderByDesc('version_number');
    }

    public function files(): HasMany
    {
        return $this->hasMany(VaultDocumentFile::class, 'vault_document_id')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public static function hasFilesTable(): bool
    {
        try {
            return Schema::hasTable('vault_document_files');
        } catch (\Throwable) {
            return false;
        }
    }

    public function currentVersionRecord(): ?VaultDocumentVersion
    {
        if (! $this->relationLoaded('versions')) {
            return $this->versions()->with('files', 'uploader')->where('is_current', true)->first()
                ?? $this->versions()->with('files', 'uploader')->first();
        }

        return $this->versions->firstWhere('is_current', true) ?? $this->versions->first();
    }

    /**
     * Past/expired/superseded versions only (excludes current active version shown on main row).
     *
     * @return \Illuminate\Support\Collection<int, VaultDocumentVersion>
     */
    public function historyVersions(): \Illuminate\Support\Collection
    {
        $versions = $this->relationLoaded('versions')
            ? $this->versions
            : $this->versions()->with('files', 'uploader')->get();

        $current = $versions->firstWhere('is_current', true) ?? $versions->first();

        return $versions->filter(function (VaultDocumentVersion $v) use ($current) {
            return ! $v->is_current && (! $current || (int) $v->id !== (int) $current->id);
        })->values();
    }

    /**
     * Count of media files attached to the current version (falls back safely to primary file_path).
     */
    public function getCurrentFileCountAttribute(): int
    {
        if ($this->relationLoaded('versions')) {
            $current = $this->versions->firstWhere('is_current', true) ?? $this->versions->first();
            if ($current) {
                if ($current->relationLoaded('files') && $current->files->isNotEmpty()) {
                    return $current->files->count();
                }

                return ! empty($current->file_path) ? 1 : 0;
            }
        }

        return ! empty($this->file_path) ? 1 : 0;
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(VaultDocumentRenewal::class, 'vault_document_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function vaultNotifications(): HasMany
    {
        return $this->hasMany(VaultNotification::class, 'vault_document_id');
    }

    public static function todayIst(): Carbon
    {
        return Carbon::now('Asia/Kolkata')->startOfDay();
    }

    public function getIssuerDisplayAttribute(): string
    {
        return (string) ($this->purchase_from ?: $this->issuing_authority ?: '—');
    }

    public function getDaysRemainingAttribute(): ?int
    {
        if ($this->is_lifetime || ! $this->expiry_date) {
            return null;
        }

        $today = self::todayIst();
        $expiry = Carbon::parse($this->expiry_date->format('Y-m-d'), 'Asia/Kolkata')->startOfDay();

        return (int) $today->diffInDays($expiry, false);
    }

    public function getIsStoppedAttribute(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_STOPPED;
    }

    /**
     * Canonical single-source status across Dashboard, Vaults, and Notifications:
     * STOPPED | PERMANENT | EXPIRED | EXPIRING_SOON (<= 15 days) | ACTIVE (> 15 days)
     */
    public function getComputedStatusAttribute(): string
    {
        if ($this->is_stopped) {
            return 'STOPPED';
        }

        if ($this->is_lifetime || ! $this->expiry_date) {
            return 'PERMANENT';
        }

        $days = $this->days_remaining;
        if ($days < 0) {
            return 'EXPIRED';
        }
        if ($days <= self::EXPIRING_SOON_DAYS) {
            return 'EXPIRING_SOON';
        }

        return 'ACTIVE';
    }

    public function getComputedStatusLabelAttribute(): string
    {
        return match ($this->computed_status) {
            'STOPPED' => 'Stopped',
            'PERMANENT' => 'Permanent',
            'EXPIRED' => 'Expired',
            'EXPIRING_SOON' => 'Expiring Soon',
            default => 'Active',
        };
    }

    public function getDaysRemainingLabelAttribute(): string
    {
        if ($this->is_stopped) {
            return $this->stopped_at
                ? 'Stopped on ' . $this->stopped_at->timezone('Asia/Kolkata')->format('d M Y')
                : 'Stopped';
        }

        if ($this->is_lifetime || ! $this->expiry_date) {
            return 'No Expiry';
        }

        $days = $this->days_remaining;
        if ($days < 0) {
            $ago = abs($days);
            return $ago === 1 ? 'Expired 1 day ago' : "Expired {$ago} days ago";
        }
        if ($days === 0) {
            return 'Expires Today';
        }
        if ($days === 1) {
            return '1 day remaining';
        }

        return "{$days} days remaining";
    }

    public function getUrgencyStatusAttribute(): string
    {
        if ($this->status === self::STATUS_ARCHIVED) {
            return self::URGENCY_ARCHIVED;
        }
        if ($this->is_stopped) {
            return self::URGENCY_STOPPED;
        }

        return match ($this->computed_status) {
            'PERMANENT' => self::URGENCY_LIFETIME,
            'EXPIRED' => self::URGENCY_EXPIRED,
            'EXPIRING_SOON' => ($this->days_remaining !== null && $this->days_remaining <= 3)
                ? self::URGENCY_CRITICAL
                : self::URGENCY_EXPIRING_SOON,
            default => self::URGENCY_VALID,
        };
    }

    public function getUrgencyLabelAttribute(): string
    {
        return $this->days_remaining_label;
    }

    public function getUrgencyColorsAttribute(): array
    {
        return match ($this->computed_status) {
            'STOPPED' => ['bg' => '#F3F4F6', 'text' => '#4B5563', 'border' => '#D1D5DB', 'solid' => '#6B7280'],
            'EXPIRED' => ['bg' => '#FEE2E2', 'text' => '#B91C1C', 'border' => '#FCA5A5', 'solid' => '#DC2626'],
            'EXPIRING_SOON' => ['bg' => '#FEF3C7', 'text' => '#B45309', 'border' => '#FCD34D', 'solid' => '#D97706'],
            'PERMANENT' => ['bg' => '#DBEAFE', 'text' => '#1D4ED8', 'border' => '#93C5FD', 'solid' => '#2563EB'],
            default => ['bg' => '#DCFCE7', 'text' => '#15803D', 'border' => '#86EFAC', 'solid' => '#16A34A'],
        };
    }

    public function getIsInsuranceAttribute(): bool
    {
        return ($this->category?->slug ?? '') === self::VAULT_INSURANCE;
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_ARCHIVED);
    }

    public function scopeActiveOperational(Builder $query): Builder
    {
        return $query->whereNotIn('status', [self::STATUS_ARCHIVED, self::STATUS_STOPPED]);
    }

    public function scopeStoppedOnly(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_STOPPED);
    }

    public function scopeInVault(Builder $query, string $slug): Builder
    {
        return $query->whereHas('category', fn ($q) => $q->where('slug', $slug));
    }

    public function scopeExpired(Builder $query): Builder
    {
        $today = self::todayIst()->toDateString();

        return $query->activeOperational()
            ->where('is_lifetime', false)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<', $today);
    }

    public function scopeExpiringInDays(Builder $query, int $days = self::EXPIRING_SOON_DAYS): Builder
    {
        $today = self::todayIst();
        $end = $today->copy()->addDays($days)->toDateString();

        return $query->activeOperational()
            ->where('is_lifetime', false)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '>=', $today->toDateString())
            ->whereDate('expiry_date', '<=', $end);
    }

    public function scopeExpiringSoon(Builder $query): Builder
    {
        return $query->expiringInDays(self::EXPIRING_SOON_DAYS);
    }

    public function scopeNeedsAttention(Builder $query, int $days = self::EXPIRING_SOON_DAYS): Builder
    {
        $end = self::todayIst()->addDays($days)->toDateString();

        return $query->activeOperational()
            ->where('is_lifetime', false)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<=', $end);
    }

    public function scopeValidOnly(Builder $query): Builder
    {
        $cutoff = self::todayIst()->addDays(self::EXPIRING_SOON_DAYS)->toDateString();

        return $query->activeOperational()
            ->where('is_lifetime', false)
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '>', $cutoff);
    }

    public function scopeLifetimeOnly(Builder $query): Builder
    {
        return $query->activeOperational()->where('is_lifetime', true);
    }

    public function scopeUploadedThisMonth(Builder $query): Builder
    {
        $start = Carbon::now('Asia/Kolkata')->startOfMonth()->timezone(config('app.timezone', 'Asia/Kolkata'));

        return $query->notArchived()->where('created_at', '>=', $start);
    }
}
