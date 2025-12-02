<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            // Add channel, keep nullable for smooth backfill; default for new rows
            $table->string('channel', 20)->nullable()->default('consumer')->after('message');
            $table->index(['order_id', 'channel'], 'chat_order_channel_idx');
        });

        // Backfill by sender role (rider -> rider, consumer -> consumer)
        DB::statement("
            UPDATE chat_messages cm
            JOIN users u ON u.id = cm.user_id
            SET cm.channel = CASE
                WHEN LOWER(u.role) = 'rider' THEN 'rider'
                WHEN LOWER(u.role) IN ('consumer','customer') THEN 'consumer'
                ELSE cm.channel
            END
            WHERE cm.channel IS NULL
        ");

        // Infer admin messages per order: prefer 'rider' if that order has rider messages, else 'consumer'
        DB::statement("
            UPDATE chat_messages cm
            SET cm.channel = 'rider'
            WHERE cm.channel IS NULL
              AND EXISTS (
                  SELECT 1
                  FROM chat_messages m2
                  JOIN users u2 ON u2.id = m2.user_id
                  WHERE m2.order_id = cm.order_id
                    AND LOWER(u2.role) = 'rider'
                  LIMIT 1
              )
        ");

        DB::statement("
            UPDATE chat_messages
            SET channel = 'consumer'
            WHERE channel IS NULL
        ");
    }

    public function down(): void
    {
        Schema::table('chat_messages', function (Blueprint $table) {
            $table->dropIndex('chat_order_channel_idx');
            $table->dropColumn('channel');
        });
    }
};
