<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'proof_of_delivery_paths')) {
                $table->json('proof_of_delivery_paths')->nullable()->after('proof_of_delivery_uploaded_at');
            }
        });
    }

      public function down(): void
    {
        if (Schema::hasColumn('orders', 'proof_of_delivery_paths')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('proof_of_delivery_paths');
            });
        }
    }
};
