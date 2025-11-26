<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('proof_of_delivery_path')->nullable()->after('proof_of_payment_path');
            $table->timestamp('proof_of_delivery_uploaded_at')->nullable()->after('proof_of_delivery_path');
            $table->boolean('quality_fee_applies')->default(false)->after('quality_fee');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['proof_of_delivery_path', 'proof_of_delivery_uploaded_at', 'quality_fee_applies']);
        });
    }
};
