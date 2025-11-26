<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('delivery_rates')) {
            Schema::create('delivery_rates', function (Blueprint $table) {
                $table->id();
                $table->decimal('base_rate', 10, 2)->default(49);
                $table->decimal('per_km_rate', 10, 2)->default(6);
                $table->timestamps();
            });

            DB::table('delivery_rates')->insert([
                'base_rate' => 49,
                'per_km_rate' => 6,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_rates');
    }
};
