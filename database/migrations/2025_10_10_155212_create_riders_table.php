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
        Schema::create('riders', function (Blueprint $table) {
            $table->id('rider_id');
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');

            $table->string('vehicle_type')->nullable();
            $table->decimal('vehicle_capacity_kilo', 12, 3)->nullable();
            $table->string('vehicle_model')->nullable();
            $table->string('vehicle_color')->nullable();
            $table->string('license_no')->nullable();
            $table->tinyInteger('status')->default(0); // 0 = pending, 1 = active
            $table->string('ref_code')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('riders');
    }
};
