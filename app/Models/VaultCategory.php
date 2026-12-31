<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VaultCategory extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'default_reminder_days',
        'color',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'default_reminder_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function documents(): HasMany
    {
        return $this->hasMany(VaultDocument::class, 'vault_category_id');
    }
}
