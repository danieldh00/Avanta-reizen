<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages from the contact form (berichten): name, contact, subject, message and the trip the visitor came from
 * (set to null when that trip is deleted). Status nieuw or afgehandeld; handling keeps who (handled_by, without FK,
 * like the audit log), when and a note, also after reopening. Office may delete a message (spam). The retention term
 * of the nightly clean-up counts from created_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->text('name');
            $table->text('email');
            $table->text('phone')->default('');
            $table->text('subject')->default('');
            $table->text('message');
            $table->foreignUuid('trip_id')->nullable()->constrained('trips')->nullOnDelete();
            $table->text('status')->default('nieuw');
            $table->timestampTz('consent_at');
            $table->timestampTz('handled_at')->nullable();
            $table->uuid('handled_by')->nullable();
            $table->text('note')->default('');
            $table->timestampsTz();
            $table->index('trip_id');
        });
        DB::statement('CREATE INDEX contact_messages_status_created_index ON contact_messages (status, created_at DESC, id)');
        DB::statement('CREATE INDEX contact_messages_created_index ON contact_messages (created_at DESC, id)');
        DB::statement("ALTER TABLE contact_messages ADD CONSTRAINT contact_messages_status_known CHECK (status IN ('nieuw', 'afgehandeld'))");
        DB::statement('ALTER TABLE contact_messages ADD CONSTRAINT contact_messages_text_lengths CHECK (length(name) <= 120 AND length(email) <= 200 AND length(phone) <= 30 AND length(subject) <= 150 AND length(message) <= 5000 AND length(note) <= 1000)');
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_messages');
    }
};
