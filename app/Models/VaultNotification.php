<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VaultNotification extends Model
{
    use HasFactory;

    public const TYPE_EXPIRING_SOON = 'EXPIRING_SOON';
    public const TYPE_EXPIRED = 'EXPIRED';
    public const TYPE_NEW_UPLOAD = 'NEW_UPLOAD';
    public const TYPE_UPDATED = 'UPDATED';
    public const TYPE_RENEWED = 'RENEWED';

    protected $fillable = [
        'vault_document_id',
        'vault_category_id',
        'version_number',
        'type',
        'milestone_key',
        'priority',
        'title',
        'document_name',
        'category_name',
        'message',
        'expiry_date_snapshot',
        'days_remaining_snapshot',
        'is_resolved',
        'resolved_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'expiry_date_snapshot' => 'date',
            'days_remaining_snapshot' => 'integer',
            'is_resolved' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(VaultDocument::class, 'vault_document_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VaultCategory::class, 'vault_category_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(VaultNotificationRead::class, 'vault_notification_id');
    }
}
