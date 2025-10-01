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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
             $table->decimal('qty', 18, 6)->default(0);
            $table->decimal('total_price', 18, 6)->default(0);
            $table->tinyInteger('status')->default(0);// 0 for pending, 1 for accepted, 2 for picked, 3 for delivered, 4 for cancelled
            $table->foreignIdFor(\App\Models\User::class, 'consumer_id')->constrained()->cascadeOnDelete();
            $table->foreignIdFor(\App\Models\ItemMaster::class, 'item_id')->constrained()->cascadeOnDelete();
            $table->foreignIdFor(\App\Models\User::class, 'rider_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
