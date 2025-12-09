<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

class CreateOrdersTable extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // If the orders table already exists, skip creating it to avoid "table already exists" errors.
        if (Schema::hasTable('orders')) {
            return;
        }

        Schema::create('orders', function (Blueprint $table) {
            $table->bigIncrements('id');
            // consumer_id will store the user id (account) — if you prefer linking to consumers table change reference later
            $table->unsignedBigInteger('consumer_id')->nullable()->index();
            // optional rider assignment
            $table->unsignedBigInteger('rider_id')->nullable()->index();
            $table->string('payment_method', 50); // 'cod' or 'gcash'
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('delivery_charge', 12, 2)->default(0);
            $table->string('status', 50)->default('pending'); // pending, awaiting_payment, paid, assigned, delivered, cancelled, etc.

            // ADDED: notes and instructions
            $table->string('note_to_seller', 255)->nullable();
            $table->string('delivery_instructions', 255)->nullable();

            // ADDED: delivery_address
            $table->text('delivery_address')->nullable();

            // ADDED: quality_fee and flag
            $table->decimal('quality_fee', 10, 2)->nullable();
            $table->boolean('quality_fee_applies')->default(false);

            // ADDED: rating, feedback_comment, feedback_images
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('feedback_comment')->nullable();
            // Use JSON for feedback_images if supported, else text
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'pgsql'])) {
                $table->json('feedback_images')->nullable();
            } else {
                $table->text('feedback_images')->nullable();
            }

            // ADDED: items as JSON or text
            $driver = DB::getDriverName();
            if (in_array($driver, ['mysql', 'pgsql'])) {
                $table->json('items')->nullable();
            } else {
                $table->text('items')->nullable();
            }

            // ADDED: GCASH/payment fields
            $table->string('qr_code_url')->nullable();
            $table->timestamp('payment_expiry')->nullable();
            $table->string('proof_of_payment_path')->nullable();

            // ADDED: proof_reference
            $table->string('proof_reference')->nullable();

            // ADDED: proof_of_delivery_path, proof_of_delivery_uploaded_at, proof_of_delivery_paths
            $table->string('proof_of_delivery_path')->nullable();
            $table->timestamp('proof_of_delivery_uploaded_at')->nullable();
            if (in_array($driver, ['mysql', 'pgsql'])) {
                $table->json('proof_of_delivery_paths')->nullable();
            } else {
                $table->text('proof_of_delivery_paths')->nullable();
            }

            // ADDED: refund fields
            $table->string('refund_status', 50)->nullable(); // pending, approved, denied
            $table->text('refund_reason')->nullable();
            $table->text('refund_evidence')->nullable(); // JSON array of stored paths

            $table->timestamps();
        });

        // Add foreign key constraints only if the referenced tables/columns actually exist.
        Schema::table('orders', function (Blueprint $table) {
            // consumer -> users.id
            if (Schema::hasTable('users')) {
                // verify users table primary key 'id' exists — Schema::hasColumn can be used if necessary
                try {
                    $table->foreign('consumer_id')->references('id')->on('users')->onDelete('set null');
                } catch (\Exception $e) {
                    // ignore foreign key creation errors here so migration continues; inspect logs if needed
                }
            }

            // rider -> riders.rider_id
            if (Schema::hasTable('riders')) {
                try {
                    $table->foreign('rider_id')->references('rider_id')->on('riders')->onDelete('set null');
                } catch (\Exception $e) {
                    // ignore FK creation errors to avoid blocking migration
                }
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Drop table if it exists
        if (Schema::hasTable('orders')) {
            Schema::dropIfExists('orders');
        }
    }
}
