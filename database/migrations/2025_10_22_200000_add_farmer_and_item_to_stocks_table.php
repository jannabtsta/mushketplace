<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            if (!Schema::hasColumn('stocks', 'farmer_id')) {
                $table->unsignedBigInteger('farmer_id')->nullable()->after('id');
            }
            if (!Schema::hasColumn('stocks', 'item_id')) {
                $table->unsignedBigInteger('item_id')->nullable()->after('farmer_id');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stocks', function (Blueprint $table) {
            if (Schema::hasColumn('stocks', 'item_id')) {
                $table->dropColumn('item_id');
            }
            if (Schema::hasColumn('stocks', 'farmer_id')) {
                $table->dropColumn('farmer_id');
            }
        });
    }
};
