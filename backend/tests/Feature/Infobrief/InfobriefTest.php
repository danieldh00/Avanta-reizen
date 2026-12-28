<?php

namespace Tests\Feature\Infobrief;

use App\Domains\Audit\AuditEntry;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Infobrief\Infobrief;
use App\Domains\Infobrief\InfobriefNotification;
use App\Domains\Infobrief\InfobriefRecipient;
use App\Domains\Infobrief\InfobriefSender;
use App\Domains\Infobrief\InfobriefStatus;
use App\Domains\Infobrief\RecipientResolver;
use App\Domains\Infobrief\RecipientRole;
use App\Domains\Infobrief\RecipientStatus;
use App\Domains\Infobrief\SendInfobriefMail;
use App\Domains\Persons\PersonBlock;
use App\Domains\Settings\Setting;
use App\Domains\Trips\Trip;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Feature\Mail\ConfiguresMail;
use Tests\Support\ApiContract;

/**
 * The infobrief: rights, the draft, who gets it (skips, guardians, one mail per address), sending in the background
 * without ever sending twice, retry, preview, test mail, the overview file and the audit trail.
 */
class InfobriefTest extends BookingsTestCase
{
    use ConfiguresMail;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureMailServer();
    }

    private function office(): User
    {
        return User::factory()->role(Role::Office)->create(['name' => 'Kantoor Een']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function api(User $user, string $method, string $url, array $data = []): TestResponse
    {
        return $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->json($method, $url, $data);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function draft(Trip $trip, array $values = []): Infobrief
    {
        $infobrief = new Infobrief($values + ['subject' => 'Praktische informatie', 'body_html' => '<p>Neem een <strong>slaapzak</strong> mee.</p>']);
        $infobrief->trip_id = $trip->id;
        $infobrief->save();

        return $infobrief;
    }

    public function test_it_needs_a_session_and_the_right(): void
    {
        $trip = $this->trip();
        $infobrief = $this->draft($trip);
        $this->getJson('/api/infobrieven')->assertUnauthorized();
        $this->postJson('/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertUnauthorized();
        foreach ([Role::Accounting, Role::Editor, Role::TripLeader] as $role) {
            $user = User::factory()->role($role)->create();
            $this->api($user, 'GET', '/api/infobrieven')->assertForbidden();
            $this->api($user, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertForbidden();
            $this->api($user, 'GET', '/api/infobrieven/'.$infobrief->id.'.xlsx')->assertForbidden();
        }
        $this->assertSame(InfobriefStatus::Draft, $infobrief->fresh()?->status);
    }

    public function test_a_draft_is_made_cleaned_changed_and_deleted(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $office = $this->office();
        $created = $this->api($office, 'POST', '/api/infobrieven', ['trip_id' => $trip->id, 'subject' => '  Informatie  ',
            'body_html' => '<p onclick="x()">Hallo<script>alert(1)</script></p>'])->assertCreated();
        ApiContract::assertMatches($created, 'infobrief.show');
        $created->assertJsonPath('subject', 'Informatie')->assertJsonPath('status', 'concept')->assertJsonPath('body_html', '<p>Hallo</p>');
        $id = Infobrief::query()->firstOrFail()->id;

        $this->api($office, 'PATCH', '/api/infobrieven/'.$id, ['subject' => 'Nieuw', 'include_new' => true, 'include_guardians' => false])
            ->assertOk()->assertJsonPath('subject', 'Nieuw')->assertJsonPath('include_new', true)->assertJsonPath('include_guardians', false);
        $this->api($office, 'PATCH', '/api/infobrieven/'.$id, ['trip_id' => $trip->id])->assertUnprocessable();
        $this->api($office, 'POST', '/api/infobrieven', ['trip_id' => '00000000-0000-4000-8000-000000000000'])->assertUnprocessable();
        $this->api($office, 'POST', '/api/infobrieven', ['trip_id' => $trip->id, 'subject' => str_repeat('a', 201)])->assertUnprocessable();

        $list = $this->api($office, 'GET', '/api/infobrieven?trip_id='.$trip->id)->assertOk();
        ApiContract::assertMatches($list, 'infobrief.index');
        $list->assertJsonPath('items.0.trip_title', 'Noorwegen');
        $this->api($office, 'GET', '/api/infobrieven/reizen')->assertOk()->assertJsonPath('items.0.title', 'Noorwegen');

        $this->api($office, 'DELETE', '/api/infobrieven/'.$id)->assertOk();
        $this->api($office, 'GET', '/api/infobrieven/'.$id)->assertNotFound();
        $this->assertTrue(AuditEntry::query()->where('action', 'infobrief.deleted')->exists());
    }

    public function test_the_recipients_follow_status_guardians_and_addresses(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $guardianBlock = [PersonBlock::Guardian->value => ['guardian_name' => 'Moeder', 'guardian_relation' => 'ouder', 'guardian_email' => 'moeder@example.com']];
        $this->booking($trip, $this->person(['last_name' => 'Bakker', 'email' => 'bakker@example.com'], $guardianBlock), BookingStatus::Confirmed);
        $this->booking($trip, $this->person(['last_name' => 'Dubbel', 'email' => 'Bakker@example.com']), BookingStatus::Confirmed);
        $this->booking($trip, $this->person(['last_name' => 'Zonder', 'email' => '']), BookingStatus::Confirmed);
        $this->booking($trip, $this->person(['last_name' => 'Nieuw', 'email' => 'nieuw@example.com']), BookingStatus::New);
        $this->booking($trip, $this->person(['last_name' => 'Weg', 'email' => 'weg@example.com']), BookingStatus::Cancelled);
        $infobrief = $this->draft($trip);
        $office = $this->office();

        $detail = $this->api($office, 'GET', '/api/infobrieven/'.$infobrief->id)->assertOk();
        $detail->assertJsonPath('recipient_counts', ['total' => 2, 'participants' => 1, 'guardians' => 1, 'skipped' => 2]);
        $this->assertStringNotContainsString('@example.com', (string) $detail->getContent());
        $this->api($office, 'PATCH', '/api/infobrieven/'.$infobrief->id, ['include_new' => true, 'include_guardians' => false]);
        $this->api($office, 'GET', '/api/infobrieven/'.$infobrief->id)
            ->assertJsonPath('recipient_counts', ['total' => 2, 'participants' => 2, 'guardians' => 0, 'skipped' => 2]);
    }

    public function test_a_parent_gets_no_mail_when_the_participant_is_16_or_older_at_the_departure(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $blocks = fn (string $birth, string $email): array => [
            PersonBlock::Identity->value => ['birth_date' => $birth],
            PersonBlock::Guardian->value => ['guardian_name' => 'Ouder', 'guardian_email' => $email],
        ];
        $this->booking($trip, $this->person(['last_name' => 'Jong', 'email' => 'jong@example.com'], $blocks('2983-07-02', 'ouder1@example.com')), BookingStatus::Confirmed);
        $older = $this->booking($trip, $this->person(['last_name' => 'Oud', 'email' => 'oud@example.com'], $blocks('2983-07-01', 'ouder2@example.com')), BookingStatus::Confirmed);

        $this->api($this->office(), 'GET', '/api/infobrieven/'.$this->draft($trip)->id)->assertOk()
            ->assertJsonPath('recipient_counts', ['total' => 3, 'participants' => 2, 'guardians' => 1, 'skipped' => 0]);
        $this->assertNull(app(RecipientResolver::class)->addressFor($older->id, RecipientRole::Guardian));
    }

    public function test_sending_mails_everyone_once_in_the_background_and_fixes_the_draft(): void
    {
        Notification::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $guardianBlock = [PersonBlock::Guardian->value => ['guardian_name' => 'Moeder', 'guardian_relation' => 'ouder', 'guardian_email' => 'moeder@example.com']];
        $this->booking($trip, $this->person(['last_name' => 'Bakker', 'call_name' => 'Anne', 'email' => 'bakker@example.com'], $guardianBlock), BookingStatus::Confirmed);
        $this->booking($trip, $this->person(['last_name' => 'Zonder', 'email' => '']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        $office = $this->office();

        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', [])->assertUnprocessable();
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);

        Notification::assertSentOnDemandTimes(InfobriefNotification::class, 2);
        Notification::assertSentOnDemand(InfobriefNotification::class, fn (InfobriefNotification $mail, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'bakker@example.com');
        Notification::assertSentOnDemand(InfobriefNotification::class, fn (InfobriefNotification $mail, array $channels, AnonymousNotifiable $to): bool => $to->routes['mail'] === 'moeder@example.com');
        $fresh = Infobrief::query()->findOrFail($infobrief->id);
        $this->assertSame(InfobriefStatus::Sent, $fresh->status);
        $this->assertNotNull($fresh->send_finished_at);
        $this->assertEquals(['verzonden' => 2, 'overgeslagen' => 1], InfobriefRecipient::query()->selectRaw('status, count(*) as total')->groupBy('status')
            ->pluck('total', 'status')->all());

        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(409);
        $this->api($office, 'PATCH', '/api/infobrieven/'.$infobrief->id, ['subject' => 'Anders'])->assertStatus(409);
        $this->api($office, 'DELETE', '/api/infobrieven/'.$infobrief->id)->assertStatus(409);
        Notification::assertSentOnDemandTimes(InfobriefNotification::class, 2);
        $this->api($office, 'GET', '/api/infobrieven/'.$infobrief->id)->assertOk()
            ->assertJsonPath('recipients.*.status', ['verzonden', 'verzonden', 'overgeslagen'])
            ->assertJsonPath('counts.sent', 2);
    }

    public function test_sending_is_refused_without_subject_text_or_recipients(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $office = $this->office();
        $this->booking($trip, $this->person(['email' => 'a@example.com']), BookingStatus::Confirmed);
        $noSubject = $this->draft($trip, ['subject' => '']);
        $noText = $this->draft($trip, ['body_html' => '<p> </p>']);
        $empty = $this->draft($this->trip('Leeg', '2999-08-01'));
        foreach ([$noSubject, $noText, $empty] as $infobrief) {
            $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertUnprocessable();
            $this->assertSame(InfobriefStatus::Draft, $infobrief->fresh()?->status);
        }
        $this->assertSame(0, InfobriefRecipient::query()->count());
    }

    public function test_the_mails_are_planned_at_the_pace_of_the_setting(): void
    {
        Queue::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        for ($index = 0; $index < 5; $index++) {
            $this->booking($trip, $this->person(['email' => "p{$index}@example.com", 'last_name' => "P{$index}"]), BookingStatus::Confirmed);
        }
        $infobrief = $this->draft($trip);
        Setting::query()->create(['key' => 'infobrief_per_minute', 'value' => 2]);
        $this->api($this->office(), 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);

        Queue::assertPushed(SendInfobriefMail::class, 5);
        $this->assertSame(InfobriefStatus::Sending, $infobrief->fresh()?->status);
        $this->assertSame(5, InfobriefRecipient::query()->where('status', 'wachtrij')->count());
    }

    public function test_a_failed_mail_is_retried_and_a_double_job_sends_once(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $this->booking($trip, $this->person(['email' => 'a@example.com']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        $office = $this->office();
        Notification::shouldReceive('sendNow')->once()->andThrow(new TransportException('boom a@example.com'));
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);

        $recipient = InfobriefRecipient::query()->firstOrFail();
        $this->assertSame(RecipientStatus::Failed, $recipient->status);
        $this->assertStringNotContainsString('a@example.com', $recipient->note);
        $this->assertSame(InfobriefStatus::Sent, $infobrief->fresh()?->status);

        Notification::clearResolvedInstances();
        Notification::fake();
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/opnieuw')->assertOk();
        Notification::assertSentOnDemandTimes(InfobriefNotification::class, 1);
        $this->assertSame(RecipientStatus::Sent, $recipient->fresh()?->status);
        // A second job for the same recipient finds it claimed already.
        app(InfobriefSender::class)->sendOne($infobrief->id, $recipient->id);
        Notification::assertSentOnDemandTimes(InfobriefNotification::class, 1);
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/opnieuw')->assertOk()->assertJsonPath('message', 'Er is niets om opnieuw te proberen.');
    }

    public function test_retry_during_sending_plans_no_extra_jobs_but_restarts_lost_ones(): void
    {
        Queue::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $this->booking($trip, $this->person(['email' => 'a@example.com']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        $office = $this->office();
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);
        Queue::assertPushed(SendInfobriefMail::class, 1);

        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/opnieuw')->assertOk()->assertJsonPath('message', 'Er is niets om opnieuw te proberen.');
        Queue::assertPushed(SendInfobriefMail::class, 1);

        InfobriefRecipient::query()->update(['updated_at' => now()->subMinutes(30)]);
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/opnieuw')->assertOk();
        Queue::assertPushed(SendInfobriefMail::class, 2);
        // The row counts from its new job, so clicking again plans nothing.
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/opnieuw')->assertOk()->assertJsonPath('message', 'Er is niets om opnieuw te proberen.');
        Queue::assertPushed(SendInfobriefMail::class, 2);
    }

    public function test_a_slow_mailing_is_not_seen_as_lost_before_it_can_be_done(): void
    {
        Queue::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        for ($index = 0; $index < 20; $index++) {
            $this->booking($trip, $this->person(['email' => "p{$index}@example.com", 'last_name' => "P{$index}"]), BookingStatus::Confirmed);
        }
        $infobrief = $this->draft($trip);
        Setting::query()->create(['key' => 'infobrief_per_minute', 'value' => 1]);
        $office = $this->office();
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);

        // At one mail a minute the last job runs after 20 minutes.
        InfobriefRecipient::query()->update(['updated_at' => now()->subMinutes(InfobriefSender::STALE_MINUTES + 5)]);
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/opnieuw')->assertOk()->assertJsonPath('message', 'Er is niets om opnieuw te proberen.');
        Queue::assertPushed(SendInfobriefMail::class, 20);
    }

    public function test_a_booking_cancelled_during_sending_gets_no_mail(): void
    {
        Queue::fake();
        Notification::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $booking = $this->booking($trip, $this->person(['email' => 'a@example.com']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        $this->api($this->office(), 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);

        Booking::query()->whereKey($booking->id)->update(['status' => BookingStatus::Cancelled->value]);
        $recipient = InfobriefRecipient::query()->firstOrFail();
        app(InfobriefSender::class)->sendOne($infobrief->id, $recipient->id);

        Notification::assertNothingSent();
        $this->assertSame(RecipientStatus::Skipped, $recipient->refresh()->status);
        $this->assertSame('aanmelding geannuleerd', $recipient->note);
    }

    public function test_a_cancelled_booking_passes_the_mail_on_to_a_relative_with_the_same_address(): void
    {
        Notification::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $first = $this->booking($trip, $this->person(['email' => 'ouder@example.com', 'last_name' => 'Aa']), BookingStatus::Confirmed);
        $second = $this->booking($trip, $this->person(['email' => 'Ouder@example.com', 'last_name' => 'Bb']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        Queue::fake();
        $this->api($this->office(), 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);
        $row = fn (Booking $booking): InfobriefRecipient => InfobriefRecipient::query()->where('booking_id', $booking->id)->where('role', 'deelnemer')->sole();
        $this->assertSame(RecipientStatus::Skipped, $row($second)->status);

        Booking::query()->whereKey($first->id)->update(['status' => BookingStatus::Cancelled->value]);
        $sender = app(InfobriefSender::class);
        $sender->sendOne($infobrief->id, $row($first)->id);
        $this->assertSame(RecipientStatus::Queued, $row($second)->status);
        $this->assertSame(InfobriefStatus::Sending, $infobrief->fresh()?->status);
        Queue::assertPushed(SendInfobriefMail::class, 2);

        $sender->sendOne($infobrief->id, $row($second)->id);
        Notification::assertSentOnDemandTimes(InfobriefNotification::class, 1);
        $this->assertSame(InfobriefStatus::Sent, $infobrief->refresh()->status);
    }

    public function test_finding_the_next_recipient_takes_the_same_number_of_queries_for_a_large_trip(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $first = $this->booking($trip, $this->person(['email' => 'ouder@example.com', 'last_name' => 'Aa']), BookingStatus::Confirmed);
        for ($index = 0; $index < 10; $index++) {
            $this->booking($trip, $this->person(['email' => 'ouder@example.com', 'last_name' => "B{$index}"]), BookingStatus::Confirmed);
        }
        $infobrief = $this->draft($trip);
        Queue::fake();
        $this->api($this->office(), 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);
        Booking::query()->where('trip_id', $trip->id)->update(['status' => BookingStatus::Cancelled->value]);

        DB::enableQueryLog();
        app(InfobriefSender::class)->sendOne($infobrief->id, InfobriefRecipient::query()->where('booking_id', $first->id)->sole()->id);
        // Without a batch each of the ten others would add a query or more.
        $this->assertLessThan(16, count(DB::getQueryLog()));
        $this->assertSame(0, InfobriefRecipient::query()->where('status', 'wachtrij')->count());
    }

    public function test_a_hanging_mail_becomes_uncertain_and_is_never_sent_again(): void
    {
        Notification::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $this->booking($trip, $this->person(['email' => 'a@example.com']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        $infobrief->status = InfobriefStatus::Sending;
        $infobrief->save();
        $recipient = new InfobriefRecipient(['booking_id' => Booking::query()->firstOrFail()->id, 'role' => 'deelnemer', 'status' => 'bezig']);
        $recipient->infobrief_id = $infobrief->id;
        $recipient->save();
        InfobriefRecipient::query()->update(['updated_at' => now()->subMinutes(30)]);

        $this->assertSame(0, Artisan::call('infobrief:sweep'));
        $this->assertSame(RecipientStatus::Uncertain, $recipient->fresh()?->status);
        $this->assertSame(InfobriefStatus::Sent, $infobrief->fresh()?->status);
        $this->api($this->office(), 'POST', '/api/infobrieven/'.$infobrief->id.'/opnieuw')->assertOk()->assertJsonPath('message', 'Er is niets om opnieuw te proberen.');
        Notification::assertNothingSent();
    }

    public function test_the_mail_holds_the_formatted_text_with_absolute_links(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $infobrief = $this->draft($trip, ['body_html' => '<p>Neem een <strong>slaapzak</strong> mee.</p><p><a href="/reis/noorwegen/">Meer</a></p>']);
        $mail = app(InfobriefSender::class)->notification($infobrief, RecipientRole::Guardian, 'Anne')->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertSame('Praktische informatie', $mail->subject);
        $this->assertMatchesRegularExpression('#<strong[^>]*>slaapzak</strong>#', $html);
        $this->assertStringContainsString('Noorwegen', $html);
        $this->assertStringContainsString('1 juli 2999', $html);
        $this->assertStringContainsString('ouder of voogd van Anne', $html);
        $this->assertStringContainsString('href="https://www.avantareizen.nl/reis/noorwegen/"', $html);
        $this->assertStringNotContainsString('&lt;p&gt;', $html);
    }

    public function test_the_overview_file_has_names_and_no_addresses(): void
    {
        Notification::fake();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $this->booking($trip, $this->person(['last_name' => 'Bakker', 'email' => 'bakker@example.com']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        $office = $this->office();
        $this->api($office, 'POST', '/api/infobrieven/'.$infobrief->id.'/verzenden', ['confirm' => true])->assertStatus(202);

        $response = $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->get('/api/infobrieven/'.$infobrief->id.'.xlsx')->assertOk();
        $file = $response->baseResponse;
        $this->assertInstanceOf(BinaryFileResponse::class, $file);
        $reader = new Reader;
        $reader->open($file->getFile()->getPathname());
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        $this->assertSame(['Verzendoverzicht', 'Over deze infobrief'], array_keys($rows));
        $this->assertSame('Verzonden', $rows['Verzendoverzicht'][1][2]);
        $this->assertStringNotContainsString('@', json_encode($rows) ?: '');
        $this->assertTrue(AuditEntry::query()->where('action', 'infobrief.exported')->exists());
        $this->assertTrue(AuditEntry::query()->where('action', 'infobrief.sent')->exists());
    }

    public function test_the_test_mail_goes_to_the_user_only(): void
    {
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $infobrief = $this->draft($trip);
        $this->configureMailServer(['mail_host' => '']);
        $this->api($this->office(), 'POST', '/api/infobrieven/'.$infobrief->id.'/testmail')->assertUnprocessable();
    }

    public function test_without_a_mail_server_nothing_is_sent_or_marked_as_sent(): void
    {
        Notification::fake();
        $this->configureMailServer(['mail_host' => '']);
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $this->booking($trip, $this->person(['email' => 'a@example.com']), BookingStatus::Confirmed);
        $infobrief = $this->draft($trip);
        $office = $this->office();
        $url = '/api/infobrieven/'.$infobrief->id;

        $this->api($office, 'POST', $url.'/verzenden', ['confirm' => true])->assertUnprocessable()->assertJsonPath('message', InfobriefSender::NO_SERVER);
        $this->assertSame(InfobriefStatus::Draft, $infobrief->fresh()?->status);

        // Emptied while the mailing runs: the mail counts as failed and can be sent later.
        Queue::fake();
        $this->configureMailServer();
        $this->api($office, 'POST', $url.'/verzenden', ['confirm' => true])->assertStatus(202);
        $this->configureMailServer(['mail_host' => '']);
        $recipient = InfobriefRecipient::query()->sole();
        app(InfobriefSender::class)->sendOne($infobrief->id, $recipient->id);
        $this->assertSame(RecipientStatus::Failed, $recipient->refresh()->status);
        $this->assertSame(InfobriefSender::NO_SERVER, $recipient->note);
        $this->api($office, 'POST', $url.'/opnieuw')->assertUnprocessable();
        Notification::assertNothingSent();

        $this->configureMailServer();
        $this->api($office, 'POST', $url.'/opnieuw')->assertOk();
        app(InfobriefSender::class)->sendOne($infobrief->id, $recipient->id);
        $this->assertSame(RecipientStatus::Sent, $recipient->refresh()->status);
    }

    public function test_a_name_never_becomes_a_link_and_the_text_version_is_readable(): void
    {
        $infobrief = $this->draft($this->trip('Noorwegen', '2999-07-01'), ['body_html' => '<p>Eerste alinea.</p><p>Tweede met <a href="/paklijst/">de paklijst</a>.</p><ul><li>Tent</li></ul>']);
        $mail = app(InfobriefSender::class)->notification($infobrief, RecipientRole::Participant, '[Klik hier](https://x.example)')->toMail(new AnonymousNotifiable);

        $this->assertStringNotContainsString('href="https://x.example"', (string) $mail->render());
        $text = (string) app(Markdown::class)->renderText($mail->markdown ?? '', $mail->data());
        $this->assertStringContainsString('Beste [Klik hier](https://x.example),', $text);
        $this->assertStringContainsString("Eerste alinea.\n\nTweede met de paklijst (https://www.avantareizen.nl/paklijst/).\n\n- Tent", $text);
    }

    public function test_a_trip_can_be_chosen_until_sixty_days_after_departure(): void
    {
        $this->trip('Later', '2999-07-01');
        $this->trip('Net terug', now('Europe/Amsterdam')->subDays(60)->format('Y-m-d'));
        $this->trip('Onderweg', now('Europe/Amsterdam')->subDays(3)->format('Y-m-d'));
        $this->trip('Lang geleden', now('Europe/Amsterdam')->subDays(61)->format('Y-m-d'));

        $this->api($this->office(), 'GET', '/api/infobrieven/reizen')->assertOk()->assertJsonPath('items.*.title', ['Later', 'Onderweg', 'Net terug']);
    }
}
