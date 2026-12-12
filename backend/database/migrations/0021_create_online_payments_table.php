<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Online payments through Mollie (2.B7), next to the manual payments (0020). One line per payment started for a
 * booking: the term it pays (aanbetaling or restant), the amount, the checkout address and the status Mollie last
 * reported. A line starts as 'starting' without a provider_ref (the row is committed before Mollie is called, so no
 * transaction stays open during the HTTP call and a double click finds the row), then gets the Mollie id. A paid line
 * becomes one row in payments (provider_ref unique there), so a notification that arrives twice registers once. No
 * personal data: only the booking, the amount and Mollie's id. The lines go with the booking.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('online_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->text('provider_ref')->nullable()->unique();
            $table->text('kind');
            $table->integer('amount_cents');
            $table->text('status')->default('starting');
            $table->text('checkout_url')->default('');
            $table->timestampTz('paid_at')->nullable();
            $table->timestampsTz();
            $table->index(['booking_id', 'created_at']);
        });
        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_kind_known CHECK (kind IN ('aanbetaling', 'restant'))");
        DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_status_known CHECK (status IN ('starting', 'open', 'pending', 'authorized', 'paid', 'canceled', 'expired', 'failed'))");
        DB::statement('ALTER TABLE online_payments ADD CONSTRAINT online_payments_amount_range CHECK (amount_cents BETWEEN 1 AND 100000000 AND length(checkout_url) <= 500 AND length(provider_ref) <= 60)');
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
    }
};
