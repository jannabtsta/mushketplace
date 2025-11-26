<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('orders', 'quality_fee')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->decimal('quality_fee', 10, 2)->nullable()->after('delivery_charge');
            });
        }
        if (!Schema::hasColumn('orders', 'quality_fee_applies')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->boolean('quality_fee_applies')->default(false)->after('quality_fee');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'quality_fee_applies')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('quality_fee_applies');
            });
        }
        if (Schema::hasColumn('orders', 'quality_fee')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('quality_fee');
            });
        }
    }
};
