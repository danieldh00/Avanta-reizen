<?php

namespace Tests\Feature\Payments;

use App\Domains\Audit\AuditEntry;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Payments\OnlinePayments;
use App\Domains\Payments\Payment;
use App\Domains\Payments\PaymentReminder;
use App\Domains\Payments\PaymentReminderNotification;
use App\Domains\Payments\PaymentReminders;
use App\Domains\Payments\PaymentSettings;
use App\Domains\Persons\Person;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Feature\Mail\ConfiguresMail;

/**
 * Payment reminders: by hand from the payment page and the daily round (switch, status, interval, maximum), the mail
 * (address, amount, pay link), the history on the payment page and the guards (mail server, cancelled, nothing open).
 */
class PaymentRemindersTest extends BookingsTestCase
{
    use ConfiguresMail;

    private int $trips = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function accountant(): User
    {
        return User::factory()->role(Role::Accounting)->create();
    }

    private function url(Booking $booking): string
    {
        return '/api/betalingen/'.$booking->id.'/herinnering';
    }

    /**
     * A booking from 30 days ago (the deposit of € 270 was due 23 days ago) for a trip far ahead.
     */
    private function overdue(BookingStatus $status = BookingStatus::Confirmed, ?Person $person = null): Booking
    {
        $booking = $this->booking($this->trip('Reis '.++$this->trips, '2027-07-01'), $person, $status);
        $booking->forceFill(['price_cents' => 129500, 'deposit_cents' => 25000, 'created_at' => now()->subDays(30)])->save();
        foreach ([['reissom', 129500], ['sgr', 500], ['boekingskosten', 1500]] as [$kind, $amount]) {
            $booking->charges()->create(['kind' => $kind, 'amount_cents' => $amount]);
        }

        return $booking;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function saveSettings(string $section, array $values): void
    {
        $group = app(SettingsRegistry::class)->group('betalingen');
        $this->assertNotNull($group);
        $target = $group->section($section);
        $this->assertNotNull($target);
        app(SettingsService::class)->update($group, $target, $values, null);
    }

    private function auto(bool $on = true): void
    {
        $this->saveSettings('herinneringen', [PaymentSettings::REMINDER_AUTO => $on]);
    }

    /**
     * @return TestResponse<Response>
     */
    private function manual(Booking $booking, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->accountant())->withHeaders(self::SPA_ORIGIN)->postJson($this->url($booking));
    }

    public function test_office_sends_a_reminder_with_the_amount_and_the_page_shows_the_history(): void
    {
        $this->configureMailServer();
        $booking = $this->overdue(BookingStatus::Confirmed, $this->person());
        $accountant = $this->accountant();

        $response = $this->manual($booking, $accountant)->assertCreated();

        Notification::assertSentTo(new AnonymousNotifiable, PaymentReminderNotification::class, function (PaymentReminderNotification $mail, array $channels, AnonymousNotifiable $to) use ($booking): bool {
            $text = implode("\n", array_map(fn (array $row): string => $row[0].': '.$row[1], $mail->rows));

            return $to->routes['mail'] === 'anne@example.com' && $mail->reference === $booking->reference && $mail->kind === 'aanbetaling'
                && $mail->late && str_contains($text, 'Nu te betalen (aanbetaling): € 270,00') && $mail->payLink === '';
        });
        $this->assertSame('handmatig', $response->json('data.reminders.items.0.trigger'));
        $this->assertSame($accountant->name, $response->json('data.reminders.items.0.created_by_name'));
        $this->assertTrue($response->json('data.reminders.can_send'));
        $this->assertSame(1, AuditEntry::query()->where('action', 'payment.reminder_sent')->count());
    }

    public function test_the_mail_carries_the_pay_link_when_online_paying_is_on(): void
    {
        $this->configureMailServer();
        $this->saveSettings('online', [PaymentSettings::MOLLIE_ENABLED => true, PaymentSettings::MOLLIE_KEY => 'test_abcdefghijklmnopqrstuvwxyz123456']);
        $booking = $this->overdue();

        $this->manual($booking)->assertCreated();

        $expected = app(OnlinePayments::class)->linkFor($booking->id);
        $this->assertStringStartsWith('https://', $expected);
        Notification::assertSentTo(new AnonymousNotifiable, PaymentReminderNotification::class, fn (PaymentReminderNotification $mail): bool => $mail->payLink === $expected);
    }

    public function test_a_second_reminder_by_hand_within_ten_minutes_is_refused(): void
    {
        $this->configureMailServer();
        $booking = $this->overdue();

        $this->manual($booking)->assertCreated();
        $this->manual($booking)->assertStatus(429);

        Notification::assertSentTimes(PaymentReminderNotification::class, 1);
        $this->assertSame(1, PaymentReminder::query()->count());
    }

    public function test_nothing_is_recorded_without_a_mail_server_or_for_a_booking_that_cannot_be_reminded(): void
    {
        $booking = $this->overdue();
        $this->manual($booking)->assertStatus(422);

        $this->configureMailServer();
        $this->manual($this->overdue(BookingStatus::Cancelled))->assertStatus(409);
        $settled = $this->overdue();
        Payment::query()->create(['booking_id' => $settled->id, 'amount_cents' => 131500, 'method' => 'bank', 'received_on' => '2027-01-02']);
        $this->manual($settled)->assertStatus(409);
        $unpriced = $this->overdue();
        $unpriced->charges()->where('kind', 'reissom')->delete();
        $this->manual($unpriced)->assertStatus(409)->assertJsonPath('message', 'De reissom van deze aanmelding is nog niet bekend. Voeg die eerst toe bij Bedragen.');

        Notification::assertNothingSent();
        $this->assertSame(0, PaymentReminder::query()->count());
    }

    public function test_only_users_with_the_payments_right_can_send_one(): void
    {
        $this->configureMailServer();
        $booking = $this->overdue();

        $this->postJson($this->url($booking))->assertUnauthorized();
        $this->manual($booking, User::factory()->role(Role::TripLeader)->create())->assertForbidden();
        $this->manual($booking, User::factory()->role(Role::Editor)->create())->assertForbidden();
    }

    public function test_the_daily_round_reminds_confirmed_overdue_bookings_once_per_interval(): void
    {
        $this->configureMailServer();
        $confirmed = $this->overdue();
        $fresh = $this->overdue(BookingStatus::New);
        $reminders = app(PaymentReminders::class);

        $this->assertSame(['sent' => 0, 'skipped' => 0, 'check' => 0], $reminders->runDaily(), 'switched off');
        $this->auto();
        $this->assertSame(['sent' => 1, 'skipped' => 1, 'check' => 0], $reminders->runDaily());
        $this->assertSame(['sent' => 0, 'skipped' => 2, 'check' => 0], $reminders->runDaily(), 'same day: within the interval');

        Notification::assertSentTimes(PaymentReminderNotification::class, 1);
        $this->assertSame(1, PaymentReminder::query()->where('booking_id', $confirmed->id)->where('trigger', 'automatisch')->count());
        $this->assertSame(0, PaymentReminder::query()->where('booking_id', $fresh->id)->count());
    }

    public function test_a_status_set_by_hand_gets_no_automatic_reminder_but_is_counted_to_check(): void
    {
        $this->configureMailServer();
        $this->auto();
        $booking = $this->overdue(BookingStatus::Paid);

        $this->assertSame(['sent' => 0, 'skipped' => 0, 'check' => 1], app(PaymentReminders::class)->runDaily());
        Notification::assertNothingSent();

        // By hand office can still send one: they see the warning on the page.
        $this->manual($booking)->assertCreated();
    }

    public function test_paying_everything_at_once_is_called_the_total_not_a_deposit(): void
    {
        $this->configureMailServer();
        $booking = $this->overdue();
        $booking->forceFill(['payment_choice' => 'totaal'])->save();

        $this->manual($booking)->assertCreated();

        Notification::assertSentTo(new AnonymousNotifiable, PaymentReminderNotification::class, function (PaymentReminderNotification $mail, array $channels, AnonymousNotifiable $to): bool {
            $text = $mail->toMail($to)->subject.implode(' ', array_map(fn (mixed $line): string => is_string($line) ? $line : '', $mail->toMail($to)->introLines));

            return str_contains($text, 'het totaalbedrag voor je reis') && str_contains($text, 'Nu te betalen (totaalbedrag)') && ! str_contains($text, '(aanbetaling)');
        });
        $this->assertSame('aanbetaling', PaymentReminder::query()->sole()->kind);
    }

    public function test_a_trip_without_a_deposit_is_not_late_for_only_the_fees(): void
    {
        $this->configureMailServer();
        $this->auto();
        $this->overdue()->forceFill(['deposit_cents' => null])->save();

        $this->assertSame(['sent' => 0, 'skipped' => 0, 'check' => 0], app(PaymentReminders::class)->runDaily());
    }

    public function test_the_round_stops_at_the_maximum_and_continues_after_the_interval(): void
    {
        $this->configureMailServer();
        $this->auto();
        $this->saveSettings('herinneringen', [PaymentSettings::REMINDER_MAX => 2]);
        $booking = $this->overdue();
        $reminders = app(PaymentReminders::class);

        foreach ([1, 2, 3] as $round) {
            $this->travel(8 * $round)->days();
            $reminders->runDaily();
        }

        $this->assertSame(2, PaymentReminder::query()->where('booking_id', $booking->id)->count());
        Notification::assertSentTimes(PaymentReminderNotification::class, 2);
    }

    public function test_skipped_bookings_do_not_starve_the_ones_behind_them(): void
    {
        $this->configureMailServer();
        $this->auto();
        for ($index = 0; $index < PaymentReminders::MAX_PER_RUN; $index++) {
            $this->overdue(BookingStatus::New)->forceFill(['created_at' => now()->subDays(31)])->save();
        }
        $last = $this->overdue();

        $this->assertSame(['sent' => 1, 'skipped' => PaymentReminders::MAX_PER_RUN, 'check' => 0], app(PaymentReminders::class)->runDaily());
        $this->assertSame(1, PaymentReminder::query()->where('booking_id', $last->id)->count());
    }

    public function test_a_failing_queue_leaves_no_attempt_behind(): void
    {
        $this->configureMailServer();
        $booking = $this->overdue();
        Notification::swap(new class extends ChannelManager
        {
            public function __construct() {}

            public function send($notifiables, $notification): never
            {
                throw new \RuntimeException('queue down');
            }
        });

        try {
            app(PaymentReminders::class)->send($booking->id, 'handmatig', $this->accountant()->id);
            $this->fail('The failure must reach the caller.');
        } catch (\RuntimeException) {
            $this->assertSame(0, PaymentReminder::query()->where('booking_id', $booking->id)->count());
            $this->assertSame(0, AuditEntry::query()->where('action', 'payment.reminder_sent')->count());
        }
    }

    public function test_the_command_runs_the_round(): void
    {
        $this->configureMailServer();
        $this->auto();
        $this->overdue();

        $command = $this->artisan('payments:remind');
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->expectsOutputToContain('1 herinneringen in de wachtrij gezet')->assertSuccessful();
    }

    public function test_the_schedule_has_the_daily_round(): void
    {
        $events = collect(app(Schedule::class)->events())->map(fn ($event): string => (string) $event->command);

        $this->assertTrue($events->contains(fn (string $command): bool => str_contains($command, 'payments:remind')));
    }
}
