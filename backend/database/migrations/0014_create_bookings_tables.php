<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bookings (aanmeldingen): one row per participant per trip (= departure). Name, address and special data live at the
 * person (persons); a booking keeps only what belongs to this booking: the answers of the form, the payment choice
 * and the price and deposit at the moment of booking (cents). Status nieuw → bevestigd → aanbetaald → betaald, side
 * branch geannuleerd. A trip with bookings cannot be deleted (RESTRICT); a person is never deleted while booked
 * (merging moves the bookings first, erasing anonymises). `source` says how the booking came in.
 *
 * booking_events: the history (status changes and notes); actor_id without FK, like the audit log.
 * booking_charges: the expected amounts (reissom, SGR, boekingskosten, later korting and more); removing keeps the row.
 * consents.booking_id now gets its FK. users.guide_id links a trip leader's account to their guide profile, for the
 * scope "own departures".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('reference')->unique();
            $table->foreignUuid('trip_id')->constrained('trips')->restrictOnDelete();
            $table->foreignUuid('person_id')->constrained('persons')->restrictOnDelete();
            $table->text('status')->default('nieuw');
            $table->text('source')->default('formulier');
            $table->text('travel_with')->default('');
            $table->boolean('earlier_trip')->default(false);
            $table->boolean('credit_card')->default(false);
            $table->boolean('driver_interest')->default(false);
            $table->boolean('driver_before')->default(false);
            $table->text('driver_when')->default('');
            $table->text('payment_choice');
            $table->integer('price_cents')->nullable();
            $table->integer('deposit_cents')->nullable();
            $table->timestampTz('consent_at');
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancel_reason')->default('');
            $table->timestampTz('status_changed_at')->nullable();
            $table->timestampTz('anonymized_at')->nullable();
            $table->timestampsTz();
            $table->index(['trip_id', 'status']);
            $table->index('person_id');
        });
        DB::statement('CREATE INDEX bookings_status_created_index ON bookings (status, created_at DESC, id)');
        DB::statement('CREATE INDEX bookings_created_index ON bookings (created_at DESC, id)');
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_known CHECK (status IN ('nieuw', 'bevestigd', 'aanbetaald', 'betaald', 'geannuleerd'))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_source_known CHECK (source IN ('formulier', 'telefoon', 'papier', 'mail', 'persoonlijk'))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_payment_choice_known CHECK (payment_choice IN ('aanbetaling', 'totaal'))");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_money_not_negative CHECK ((price_cents IS NULL OR price_cents >= 0) AND (deposit_cents IS NULL OR deposit_cents >= 0))');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_text_lengths CHECK (length(travel_with) <= 200 AND length(driver_when) <= 200 AND length(cancel_reason) <= 1000)');

        Schema::create('booking_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->text('from_status')->nullable();
            $table->text('to_status')->nullable();
            $table->uuid('actor_id')->nullable();
            $table->text('note')->default('');
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement('CREATE INDEX booking_events_booking_index ON booking_events (booking_id, created_at, id)');
        DB::statement('ALTER TABLE booking_events ADD CONSTRAINT booking_events_note_length CHECK (length(note) <= 1000)');

        Schema::create('booking_charges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->text('kind');
            $table->text('description')->default('');
            $table->integer('amount_cents');
            $table->uuid('created_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('removed_at')->nullable();
            $table->uuid('removed_by')->nullable();
            $table->index('booking_id');
        });
        DB::statement("ALTER TABLE booking_charges ADD CONSTRAINT booking_charges_kind_known CHECK (kind IN ('reissom', 'boekingskosten', 'sgr', 'korting', 'annulering', 'overig'))");
        DB::statement('ALTER TABLE booking_charges ADD CONSTRAINT booking_charges_amount_range CHECK (amount_cents BETWEEN -100000000 AND 100000000 AND length(description) <= 200)');

        Schema::table('consents', function (Blueprint $table) {
            $table->foreign('booking_id')->references('id')->on('bookings')->nullOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('guide_id')->nullable()->constrained('guides')->nullOnDelete();
            $table->index('guide_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('guide_id');
        });
        Schema::table('consents', function (Blueprint $table) {
            $table->dropForeign(['booking_id']);
        });
        Schema::dropIfExists('booking_charges');
        Schema::dropIfExists('booking_events');
        Schema::dropIfExists('bookings');
    }
};
