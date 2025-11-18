<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (!Schema::hasColumn('orders', 'refund_status')) {
                    $table->string('refund_status', 50)->nullable()->after('proof_of_payment_path');
                }
                if (!Schema::hasColumn('orders', 'refund_reason')) {
                    $table->text('refund_reason')->nullable()->after('refund_status');
                }
                if (!Schema::hasColumn('orders', 'refund_evidence')) {
                    $table->text('refund_evidence')->nullable()->after('refund_reason');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'refund_evidence')) {
                    $table->dropColumn('refund_evidence');
                }
                if (Schema::hasColumn('orders', 'refund_reason')) {
                    $table->dropColumn('refund_reason');
                }
                if (Schema::hasColumn('orders', 'refund_status')) {
                    $table->dropColumn('refund_status');
                }
            });
        }
    }
};
