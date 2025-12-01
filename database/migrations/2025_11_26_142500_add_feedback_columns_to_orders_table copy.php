<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'rating')) {
                $table->unsignedTinyInteger('rating')->nullable()->after('status');
            }
            if (!Schema::hasColumn('orders', 'feedback_comment')) {
                $table->text('feedback_comment')->nullable()->after('rating');
            }
            if (!Schema::hasColumn('orders', 'feedback_images')) {
                $table->json('feedback_images')->nullable()->after('feedback_comment');
            }
        });
    }

    public function down()
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['rating', 'feedback_comment', 'feedback_images']);
        });
    }
};
