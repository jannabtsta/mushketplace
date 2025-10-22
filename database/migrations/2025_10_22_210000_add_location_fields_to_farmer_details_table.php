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
        Schema::table('farmer_details', function (Blueprint $table) {
            if (!Schema::hasColumn('farmer_details', 'barangay')) {
                $table->string('barangay')->nullable()->after('business_address');
            }
            if (!Schema::hasColumn('farmer_details', 'municipality')) {
                $table->string('municipality')->nullable()->after('barangay');
            }
            if (!Schema::hasColumn('farmer_details', 'province')) {
                $table->string('province')->nullable()->after('municipality');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('farmer_details', function (Blueprint $table) {
            if (Schema::hasColumn('farmer_details', 'province')) {
                $table->dropColumn('province');
            }
            if (Schema::hasColumn('farmer_details', 'municipality')) {
                $table->dropColumn('municipality');
            }
            if (Schema::hasColumn('farmer_details', 'barangay')) {
                $table->dropColumn('barangay');
            }
        });
    }
};
