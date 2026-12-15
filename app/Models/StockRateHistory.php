<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class StockRateHistory extends Model
{
    protected $fillable = [
        'product_id',
        'stage',
        'grade',
        'rate',
        'previous_rate',
        'effective_at',
        'changed_by',
        'source',
    ];

    protected $casts = [
        'rate'          => 'decimal:2',
        'previous_rate' => 'decimal:2',
        'effective_at'  => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public static function normalizeStage(?string $stage): ?string
    {
        $raw = strtoupper(trim((string) ($stage ?? '')));
        if ($raw === '') {
            return null;
        }

        return match ($raw) {
            'FG', 'FINISHED' => 'FINISHED',
            'PKG', 'PM', 'PACKAGING' => 'PACKAGING',
            'SEMI' => 'SEMI',
            'RAW' => 'RAW',
            default => $raw,
        };
    }

    public static function normalizeGrade(?string $grade): string
    {
        $raw = strtoupper(trim((string) ($grade ?? '')));
        return in_array($raw, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true)
            ? 'NONE'
            : $raw;
    }

    /**
     * Ensure stock_rate_histories exists if code runs before migrations.
     */
    public static function ensureTableExists(): bool
    {
        try {
            if (Schema::hasTable('stock_rate_histories')) {
                return true;
            }

            Schema::create('stock_rate_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->string('stage', 50)->nullable();
                $table->string('grade', 100)->nullable();
                $table->decimal('rate', 12, 2);
                $table->decimal('previous_rate', 12, 2)->nullable();
                $table->timestamp('effective_at')->index();
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->string('source', 50)->nullable();
                $table->timestamps();

                $table->index(['product_id', 'stage', 'grade', 'effective_at'], 'srh_lookup_idx');
            });

            return Schema::hasTable('stock_rate_histories');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Record a rate change or initial snapshot for either a base product (stage = null)
     * or a stage/grade override (stage != null).
     */
    public static function recordChange(
        int $productId,
        ?string $stage,
        ?string $grade,
        float $newRate,
        ?float $previousRate,
        string $source = 'rate_update',
        ?int $changedBy = null,
        ?Carbon $effectiveAt = null
    ): void {
        if (!static::ensureTableExists()) {
            return;
        }

        $normStage = static::normalizeStage($stage);
        $normGrade = $normStage !== null ? static::normalizeGrade($grade) : null;
        $newRounded = round($newRate, 2);
        $prevRounded = $previousRate !== null ? round($previousRate, 2) : null;

        $existingQuery = static::where('product_id', $productId);
        if ($normStage === null) {
            $existingQuery->whereNull('stage')->whereNull('grade');
        } else {
            $existingQuery->where('stage', $normStage)->where('grade', $normGrade);
        }

        $latest = (clone $existingQuery)->orderByDesc('effective_at')->orderByDesc('id')->first();
        if ($latest && round((float) $latest->rate, 2) === $newRounded) {
            return;
        }

        static::create([
            'product_id'    => $productId,
            'stage'         => $normStage,
            'grade'         => $normGrade,
            'rate'          => $newRounded,
            'previous_rate' => $prevRounded,
            'effective_at'  => $effectiveAt ?? now(),
            'changed_by'    => $changedBy ?? (session('auth_user')['id'] ?? auth()->id()),
            'source'        => $source,
        ]);
    }

    /**
     * Given chronological history rows (effective_at ASC, id ASC) for one key,
     * resolve the rate in effect at the cutoff timestamp, or null if no rate existed then.
     */
    public static function resolveRateAtCutoff(array $sortedRows, string $cutoffStr): ?float
    {
        if (empty($sortedRows)) {
            return null;
        }

        $latestAtOrBefore = null;
        $earliestAfter = null;

        foreach ($sortedRows as $row) {
            $effStr = $row->effective_at instanceof Carbon
                ? $row->effective_at->format('Y-m-d H:i:s')
                : Carbon::parse($row->effective_at)->format('Y-m-d H:i:s');

            if ($effStr <= $cutoffStr) {
                $latestAtOrBefore = $row;
            } elseif ($earliestAfter === null) {
                $earliestAfter = $row;
            }
        }

        if ($latestAtOrBefore !== null) {
            return (float) $latestAtOrBefore->rate;
        }

        if ($earliestAfter !== null && $earliestAfter->previous_rate !== null) {
            return (float) $earliestAfter->previous_rate;
        }

        return null;
    }
}
