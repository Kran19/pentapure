<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class DispatchLog extends Model
{
    public const LR_MODES = [
        'OUR_EECO'        => 'OUR EECO',
        'OUR_BOLERO'      => 'OUR BOLERO',
        'LOCAL_TRANSPORT' => 'LOCAL TRANSPORT',
        'PRIVATE_VEHICLE' => 'PRIVATE VEHICLE',
        'NO_BOOKING'      => 'NO BOOKING',
    ];

    public const LR_MODE_ICONS = [
        'OUR_EECO'        => '🚐',
        'OUR_BOLERO'      => '🚙',
        'LOCAL_TRANSPORT' => '🚛',
        'PRIVATE_VEHICLE' => '🚗',
        'NO_BOOKING'      => '🚫',
    ];

    protected static bool $lrTypeColumnChecked = false;

    protected $fillable = ['user_id', 'order_id', 'transporter_id', 'lr_image_path', 'lr_type', 'driver_no', 'vehicle_no', 'lr_no', 'notes'];

    public static function ensureLrTypeColumnExists(): void
    {
        if (self::$lrTypeColumnChecked) {
            return;
        }
        try {
            if (Schema::hasTable('dispatch_logs') && !Schema::hasColumn('dispatch_logs', 'lr_type')) {
                Schema::table('dispatch_logs', function (Blueprint $table) {
                    $table->string('lr_type', 50)->nullable()->after('lr_image_path');
                });
            }
            self::$lrTypeColumnChecked = true;
        } catch (\Throwable $ignored) {
        }
    }

    public static function normalizeLrType(?string $value): ?string
    {
        $clean = strtoupper(trim((string) $value));
        if ($clean === '') {
            return null;
        }
        $key = preg_replace('/[\s\-]+/', '_', $clean);
        if (isset(self::LR_MODES[$key])) {
            return $key;
        }
        foreach (self::LR_MODES as $modeKey => $label) {
            if ($clean === strtoupper($label)) {
                return $modeKey;
            }
        }
        return null;
    }

    public static function lrTypeLabel(?string $value): ?string
    {
        $key = self::normalizeLrType($value);
        return $key ? self::LR_MODES[$key] : null;
    }

    public static function lrModeIcon(?string $value): string
    {
        $key = self::normalizeLrType($value);
        return ($key && isset(self::LR_MODE_ICONS[$key])) ? self::LR_MODE_ICONS[$key] : '🚚';
    }

    public function getLrTypeLabelAttribute(): ?string
    {
        return self::lrTypeLabel($this->lr_type);
    }

    public function dispatchItems(): HasMany
    {
        return $this->hasMany(DispatchLogItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function transporter(): BelongsTo
    {
        return $this->belongsTo(Transporter::class);
    }

    protected static function booted()
    {
        static::created(function ($log) {
            $admins = \App\Models\User::where('role', 'ADMIN')->get();
            $message = "{$log->user->name} dispatched order #{$log->order_id}";
            foreach ($admins as $admin) {
                $admin->notify(new \App\Notifications\UserActivityNotification('Dispatch Alert', $message, route('admin.logs')));
            }
        });
    }
}
