<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VaultDocumentRenewal extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'vault_document_id',
        'action_type',
        'previous_expiry_date',
        'new_expiry_date',
        'renewal_cost',
        'previous_file_path',
        'previous_file_name',
        'previous_file_mime',
        'remarks',
        'performed_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_expiry_date' => 'date',
            'new_expiry_date' => 'date',
            'renewal_cost' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(VaultDocument::class, 'vault_document_id');
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
