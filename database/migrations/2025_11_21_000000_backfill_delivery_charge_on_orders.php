<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();

        // Backfill NULL delivery_charge using user's delivery_fee if present, else 0.
        try {
            // MySQL-style UPDATE with JOIN
            DB::statement("
                UPDATE orders o
                LEFT JOIN users u ON u.id = o.consumer_id
                SET o.delivery_charge = COALESCE(u.delivery_fee, 0)
                WHERE o.delivery_charge IS NULL
            ");
        } catch (\Throwable $e) {
            // Fallback: set NULLs to 0 if join/update fails
            DB::statement("UPDATE orders SET delivery_charge = 0 WHERE delivery_charge IS NULL");
        }

        // Attempt to alter column to NOT NULL DEFAULT 0 (MySQL)
        try {
            if ($driver === 'mysql') {
                DB::statement("ALTER TABLE orders MODIFY delivery_charge DECIMAL(12,2) NOT NULL DEFAULT 0");
            } elseif ($driver === 'pgsql') {
                DB::statement("ALTER TABLE orders ALTER COLUMN delivery_charge SET DEFAULT 0");
                DB::statement("UPDATE orders SET delivery_charge = 0 WHERE delivery_charge IS NULL");
                DB::statement("ALTER TABLE orders ALTER COLUMN delivery_charge SET NOT NULL");
            } else {
                // Other drivers: ensure no NULLs remain; altering left to DBA/ops
            }
        } catch (\Throwable $e) {
            // If altering fails (missing doctrine/dbal or permission), we've still backfilled values so API fallback will work.
        }
    }

    public function down(): void
    {
        $driver = DB::getDriverName();

        // Revert NOT NULL/default if possible (make nullable again)
        try {
            if ($driver === 'mysql') {
                DB::statement("ALTER TABLE orders MODIFY delivery_charge DECIMAL(12,2) NULL DEFAULT NULL");
            } elseif ($driver === 'pgsql') {
                DB::statement("ALTER TABLE orders ALTER COLUMN delivery_charge DROP NOT NULL");
                DB::statement("ALTER TABLE orders ALTER COLUMN delivery_charge DROP DEFAULT");
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }
};
