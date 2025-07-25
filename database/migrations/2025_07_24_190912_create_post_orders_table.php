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
        Schema::create('post_orders', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_order_id');
            $table->foreign('request_order_id')->references('id')->on('request_orders');
            $table->unsignedBigInteger('farmer_id');
            $table->foreign('farmer_id')->references('id')->on('users');
            $table->decimal('qty', 18, 6)->default(0);
            $table->decimal('total_price', 18, 6)->default(0);
            $table->tinyInteger('status')->default(0); // 0 for pending, 1 for accepted, 2 for picked, 3 for delivered, 4 for cancelled
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('post_orders');
    }
};
