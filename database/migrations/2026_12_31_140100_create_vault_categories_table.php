<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('vault_categories')) {
            Schema::create('vault_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->string('slug', 120)->unique();
                $table->unsignedSmallInteger('default_reminder_days')->default(30);
                $table->string('color', 20)->default('#D88A00');
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $now = now();
        $defaults = [
            ['name' => 'Licenses & Permits', 'slug' => 'licenses-permits', 'default_reminder_days' => 45, 'color' => '#D88A00'],
            ['name' => 'Certificates', 'slug' => 'certificates', 'default_reminder_days' => 30, 'color' => '#0D9488'],
            ['name' => 'GST & Tax Compliance', 'slug' => 'gst-tax-compliance', 'default_reminder_days' => 30, 'color' => '#2563EB'],
            ['name' => 'Agreements & Contracts', 'slug' => 'agreements-contracts', 'default_reminder_days' => 45, 'color' => '#7C3AED'],
            ['name' => 'Insurance Policies', 'slug' => 'insurance-policies', 'default_reminder_days' => 30, 'color' => '#DC2626'],
            ['name' => 'Vehicle & Plant Safety', 'slug' => 'vehicle-plant-safety', 'default_reminder_days' => 30, 'color' => '#EA580C'],
        ];

        foreach ($defaults as $cat) {
            DB::table('vault_categories')->insertOrIgnore([
                'name' => $cat['name'],
                'slug' => $cat['slug'],
                'default_reminder_days' => $cat['default_reminder_days'],
                'color' => $cat['color'],
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vault_categories');
    }
};
