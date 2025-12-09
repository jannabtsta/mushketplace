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
        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('farmer_id')->nullable();
            $table->unsignedBigInteger('item_id')->nullable();
            $table->string('variant')->nullable();
            $table->decimal('qty', 18, 6)->default(0);
            $table->decimal('total_sales', 18, 6)->default(0);
            $table->date('harvest_date')->nullable();
            $table->tinyInteger('status')->default(0);// 0 - available, 1 - sold out, 2 - expired

          $table->timestamps();
    /** $table->foreignIdFor(\App\Models\FarmerDetail::class)->constrained()->cascadeOnDelete();$table->foreignIdFor(\App\Models\ItemMaster::class, 'item_id')->constrained('item_masters')->cascadeOnDelete();$table->timestamps();*/

            // $table->foreignId('farmer__details_id')->constrained('farmer__details')->onDelete('cascade');

        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stocks');
    }
};
