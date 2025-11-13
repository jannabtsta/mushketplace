<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddVehicleCapacityToRidersTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('riders') && ! Schema::hasColumn('riders', 'vehicle_capacity_kilo')) {
            Schema::table('riders', function (Blueprint $table) {
                // capacity in kilograms, nullable; change precision/scale if you prefer
                $table->decimal('vehicle_capacity_kilo', 12, 3)->nullable()->after('vehicle_type');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('riders') && Schema::hasColumn('riders', 'vehicle_capacity_kilo')) {
            Schema::table('riders', function (Blueprint $table) {
                $table->dropColumn('vehicle_capacity_kilo');
            });
        }
    }
}
