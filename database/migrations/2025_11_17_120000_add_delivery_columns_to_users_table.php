<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'delivery_distance_km')) {
                $table->decimal('delivery_distance_km', 8, 2)->nullable()->after('birth_day');
            }
            if (!Schema::hasColumn('users', 'delivery_fee')) {
                $table->decimal('delivery_fee', 8, 2)->nullable()->after('delivery_distance_km');
            }
            if (!Schema::hasColumn('users', 'accepted_terms')) {
                $table->boolean('accepted_terms')->default(false)->after('delivery_fee');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'accepted_terms')) {
                $table->dropColumn('accepted_terms');
            }
            if (Schema::hasColumn('users', 'delivery_fee')) {
                $table->dropColumn('delivery_fee');
            }
            if (Schema::hasColumn('users', 'delivery_distance_km')) {
                $table->dropColumn('delivery_distance_km');
            }
        });
    }
};
