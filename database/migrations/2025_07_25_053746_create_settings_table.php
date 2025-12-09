<?php

use App\Models\Setting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('qty', 18, 6)->default(0);
            $table->decimal('sell_price', 18, 6)->default(0);
            $table->decimal('get_price', 18, 6)->default(0);
            $table->decimal('cancel_min')->default(0);
            $table->decimal('min_qty', 18, 6)->default(0);
            $table->decimal('max_qty', 18, 6)->default(0);
            $table->tinyInteger('status')->default(0);
            $table->string('gcash_qr')->nullable(); // FIXED: removed ->after('status')
            $table->timestamps();
        });

        Setting::create([
            'name' => 'Default Setting',
            'qty' => 1,
            'sell_price' => 100,
            'get_price' => 80,
            'cancel_min' => 480,
            'min_qty' => 1,
            'max_qty' => 10,
            'status' => 1, // Active by default
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
