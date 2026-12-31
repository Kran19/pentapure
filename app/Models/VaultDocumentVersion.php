<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
