<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payments received for a booking (betalingen): amount in cents (negative for a refund or correction), method, the day
 * it was received and a note. A payment is never changed or removed; a mistake is corrected with a new line of method
 * correctie. The expected amounts are booking_charges (0014); balance, deposit, due dates and payment status are always
 * calculated, never stored. provider_ref is the transaction of the online payment provider (2.B7), unique so a
 * notification that arrives twice registers once. created_by without FK, like the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->integer('amount_cents');
            $table->text('method');
            $table->date('received_on');
            $table->text('note')->default('');
            $table->text('provider_ref')->nullable()->unique();
            $table->uuid('created_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['booking_id', 'received_on']);
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_method_known CHECK (method IN ('bank', 'ideal', 'contant', 'correctie'))");
        DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_amount_range CHECK (amount_cents <> 0 AND amount_cents BETWEEN -100000000 AND 100000000 AND length(note) <= 500 AND length(provider_ref) <= 60)');
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
