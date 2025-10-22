<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('rider_referrals', function (Blueprint $table) {
            // make name nullable to avoid migration issues for existing rows
            $table->string('name')->nullable()->after('code');
        });
    }

    public function down()
    {
        Schema::table('rider_referrals', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};
