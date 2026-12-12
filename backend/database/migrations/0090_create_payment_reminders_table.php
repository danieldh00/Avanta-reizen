<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Payment reminders to the traveller (3.2, Payments): which term, when, by whom (a user, or null for the daily round)
 * and whether the mail was handed to the mail queue. Never the address or the content of the mail. A line is written
 * (under the lock of the booking) before the mail is queued, so overlapping rounds never mail twice; a failed delivery
 * shows in the failed jobs of Beheer. The lines go with the booking. created_by without FK, like the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->text('kind');
            $table->text('trigger');
            $table->uuid('created_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['booking_id', 'kind', 'created_at']);
        });
        DB::statement("ALTER TABLE payment_reminders ADD CONSTRAINT payment_reminders_kind_known CHECK (kind IN ('aanbetaling', 'restant'))");
        DB::statement("ALTER TABLE payment_reminders ADD CONSTRAINT payment_reminders_trigger_known CHECK (trigger IN ('handmatig', 'automatisch'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_reminders');
    }
};
