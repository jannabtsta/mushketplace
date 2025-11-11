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
            // item_id FK to item_masters
            $table->foreignIdFor(\App\Models\ItemMaster::class, 'item_id')->constrained('item_masters')->cascadeOnDelete();
            // optional variant (string) preserved for legacy records / manual overrides
            $table->string('variant')->nullable();
            // qty and total_sales
            $table->decimal('qty', 18, 6)->default(0);
            $table->decimal('total_sales', 18, 6)->default(0);
            $table->date('harvest_date')->nullable();
            // farmer_id FK to farmer_details (nullable)
            $table->foreignIdFor(\App\Models\FarmerDetail::class, 'farmer_id')->nullable()->constrained('farmer_details')->nullOnDelete();
            $table->tinyInteger('status')->default(0); // 0 - available, 1 - sold out, 2 - expired

            $table->timestamps();

            // ...existing code...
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
