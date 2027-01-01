<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VaultDocumentFile extends Model
{
    use HasFactory;

    protected $fillable = [
        'vault_document_id',
        'vault_document_version_id',
        'sort_order',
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
            'sort_order' => 'integer',
            'file_size' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(VaultDocument::class, 'vault_document_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(VaultDocumentVersion::class, 'vault_document_version_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getIsImageAttribute(): bool
    {
        return $this->file_mime !== null && str_starts_with($this->file_mime, 'image/');
    }

    public function getFileSizeKbAttribute(): ?float
    {
        return $this->file_size ? round($this->file_size / 1024, 1) : null;
    }
}
