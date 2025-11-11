<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        // Only add the column if it doesn't already exist to avoid duplicate-column errors
        if (!Schema::hasColumn('rider_referrals', 'name')) {
            Schema::table('rider_referrals', function (Blueprint $table) {
                // make name nullable to avoid migration issues for existing rows
                $table->string('name')->nullable()->after('code');
            });
        }
    }

    public function down()
    {
        // Only drop the column if it exists
        if (Schema::hasColumn('rider_referrals', 'name')) {
            Schema::table('rider_referrals', function (Blueprint $table) {
                $table->dropColumn('name');
            });
        }
    }
};
