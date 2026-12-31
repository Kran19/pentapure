<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VaultActivityLog extends Model
{
    public $timestamps = false;

    public const TYPE_USER_LOGIN = 'USER_LOGIN';
    public const TYPE_USER_LOGOUT = 'USER_LOGOUT';
    public const TYPE_DOCUMENT_UPLOADED = 'DOCUMENT_UPLOADED';
    public const TYPE_DOCUMENT_VIEWED = 'DOCUMENT_VIEWED';
    public const TYPE_DOCUMENT_PREVIEWED = 'DOCUMENT_PREVIEWED';
    public const TYPE_DOCUMENT_DOWNLOADED = 'DOCUMENT_DOWNLOADED';
    public const TYPE_DOCUMENT_UPDATED = 'DOCUMENT_UPDATED';
    public const TYPE_VERSION_CREATED = 'VERSION_CREATED';
    public const TYPE_POLICY_RENEWED = 'POLICY_RENEWED';
    public const TYPE_DOCUMENT_STOPPED = 'DOCUMENT_STOPPED';
    public const TYPE_DOCUMENT_RESUMED = 'DOCUMENT_RESUMED';
    public const TYPE_NOTIFICATION_READ = 'NOTIFICATION_READ';

    protected $fillable = [
        'user_id',
        'user_name',
        'user_role',
        'activity_type',
        'vault_document_id',
        'document_name',
        'vault_category_id',
        'category_name',
        'version_number',
        'description',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(VaultDocument::class, 'vault_document_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(VaultCategory::class, 'vault_category_id');
    }

    public function getActivityLabelAttribute(): string
    {
        $labels = self::labels();
        $type = (string) ($this->activity_type ?? '');

        return $labels[$type] ?? ucwords(strtolower(str_replace('_', ' ', $type)));
    }

    public static function labels(): array
    {
        return [
            self::TYPE_USER_LOGIN => 'User Login',
            self::TYPE_USER_LOGOUT => 'User Logout',
            self::TYPE_DOCUMENT_UPLOADED => 'Document Uploaded',
            self::TYPE_DOCUMENT_VIEWED => 'Document Viewed',
            self::TYPE_DOCUMENT_PREVIEWED => 'Document Previewed',
            self::TYPE_DOCUMENT_DOWNLOADED => 'Document Downloaded',
            self::TYPE_DOCUMENT_UPDATED => 'Document Updated',
            self::TYPE_VERSION_CREATED => 'New Version Created',
            self::TYPE_POLICY_RENEWED => 'Insurance Policy Renewed',
            self::TYPE_DOCUMENT_STOPPED => 'Policy / Document Stopped',
            self::TYPE_DOCUMENT_RESUMED => 'Policy / Document Resumed',
            self::TYPE_NOTIFICATION_READ => 'Notification Read',
        ];
    }
}
