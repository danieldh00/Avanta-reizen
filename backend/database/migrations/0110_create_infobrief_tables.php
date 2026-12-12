<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The infobrief: the mailing of office to the participants of one departure. `infobrieven` holds the draft (subject
 * and formatted text) and, once sent, the fixed content and the times; `infobrief_recipients` holds one row per
 * recipient (participant or parent/guardian) with its state. A recipient row never holds an e-mail address: the
 * address is looked up when the mail is sent, so erasing a person leaves no copy here. Never sent twice: unique per
 * infobrief, booking and role. A sent infobrief stays with its overview; it only disappears with its trip (CASCADE).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('infobrieven', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->text('subject')->default('');
            $table->text('body_html')->default('');
            $table->boolean('include_new')->default(false);
            $table->boolean('include_guardians')->default(true);
            $table->text('status')->default('concept');
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->uuid('sent_by')->nullable();
            $table->timestampTz('send_started_at')->nullable();
            $table->timestampTz('send_finished_at')->nullable();
            $table->timestampsTz();
            $table->index(['trip_id', 'created_at']);
        });
        DB::statement("ALTER TABLE infobrieven ADD CONSTRAINT infobrieven_status_known CHECK (status IN ('concept', 'verzenden', 'verzonden'))");
        DB::statement('ALTER TABLE infobrieven ADD CONSTRAINT infobrieven_text_lengths CHECK (length(subject) <= 200 AND length(body_html) <= 100000)');

        Schema::create('infobrief_recipients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('infobrief_id')->constrained('infobrieven')->cascadeOnDelete();
            $table->foreignUuid('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->text('role');
            $table->text('status');
            $table->text('note')->default('');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();
            $table->unique(['infobrief_id', 'booking_id', 'role']);
            $table->index(['infobrief_id', 'status']);
        });
        DB::statement("ALTER TABLE infobrief_recipients ADD CONSTRAINT infobrief_recipients_role_known CHECK (role IN ('deelnemer', 'ouder_voogd'))");
        DB::statement("ALTER TABLE infobrief_recipients ADD CONSTRAINT infobrief_recipients_status_known CHECK (status IN ('wachtrij', 'bezig', 'verzonden', 'mislukt', 'overgeslagen', 'onzeker'))");
        DB::statement('ALTER TABLE infobrief_recipients ADD CONSTRAINT infobrief_recipients_note_length CHECK (length(note) <= 300)');
    }

    public function down(): void
    {
        Schema::dropIfExists('infobrief_recipients');
        Schema::dropIfExists('infobrieven');
    }
};
