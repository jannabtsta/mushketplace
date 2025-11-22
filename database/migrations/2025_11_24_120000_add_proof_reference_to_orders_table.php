<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('orders') && !Schema::hasColumn('orders', 'proof_reference')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('proof_reference')->nullable()->after('proof_of_payment_path');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders') && Schema::hasColumn('orders', 'proof_reference')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('proof_reference');
            });
        }
    }
};
