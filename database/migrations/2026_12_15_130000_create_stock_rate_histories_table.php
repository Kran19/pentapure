<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('stock_rate_histories')) {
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
        }

        // Seed baseline snapshots for existing products and stage/grade limits
        if (Schema::hasTable('stock_rate_histories') && DB::table('stock_rate_histories')->count() === 0) {
            $now = now();
            $rows = [];

            if (Schema::hasTable('products')) {
                $products = DB::table('products')->select('id', 'rate', 'created_at', 'updated_at')->get();
                foreach ($products as $product) {
                    $rate = (float) ($product->rate ?? 0);
                    $effAt = $product->created_at ?? $product->updated_at ?? $now;
                    $rows[] = [
                        'product_id'    => $product->id,
                        'stage'         => null,
                        'grade'         => null,
                        'rate'          => round($rate, 2),
                        'previous_rate' => round($rate, 2),
                        'effective_at'  => $effAt,
                        'changed_by'    => null,
                        'source'        => 'migration_seed',
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ];
                }
            }

            if (Schema::hasTable('stock_limits') && Schema::hasColumn('stock_limits', 'rate')) {
                $limits = DB::table('stock_limits')->whereNotNull('rate')->get();
                foreach ($limits as $lim) {
                    $st = strtoupper(trim((string) ($lim->stage ?? '')));
                    if (in_array($st, ['FG', 'FINISHED'], true)) {
                        $st = 'FINISHED';
                    } elseif (in_array($st, ['PKG', 'PM', 'PACKAGING'], true)) {
                        $st = 'PACKAGING';
                    } elseif ($st === '') {
                        $st = null;
                    }

                    $gr = strtoupper(trim((string) ($lim->grade ?? '')));
                    if (in_array($gr, ['', 'NONE', 'N/A', 'NA', 'N / A', 'DEFAULT', 'NULL', '-'], true)) {
                        $gr = 'NONE';
                    }

                    $rate = (float) $lim->rate;
                    $effAt = $lim->created_at ?? $lim->updated_at ?? $now;
                    $rows[] = [
                        'product_id'    => $lim->product_id,
                        'stage'         => $st,
                        'grade'         => $st !== null ? $gr : null,
                        'rate'          => round($rate, 2),
                        'previous_rate' => $rate > 0 ? round($rate, 2) : null,
                        'effective_at'  => $effAt,
                        'changed_by'    => null,
                        'source'        => 'migration_seed',
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ];
                }
            }

            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('stock_rate_histories')->insert($chunk);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_rate_histories');
    }
};
