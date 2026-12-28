<?php

namespace App\Domains\Payments;

use App\Domains\Audit\AuditLog;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Mail\MailServer;
use App\Domains\Mail\MailText;
use App\Domains\Persons\PersonDirectory;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Payment reminders to the traveller. Office sends one by hand from the payment page; with `payment_reminder_auto` on
 * the daily round (payments:remind) reminds every confirmed booking with an overdue term, at most `payment_reminder_max`
 * times per term and not more often than every `payment_reminder_every_days` days. The attempt is written under the
 * lock of the booking before the mail is queued, so overlapping requests or rounds never mail twice. No reminder for a
 * cancelled or anonymised booking, without an address, or when nothing is open. A booking that is still 'nieuw' is
 * never reminded automatically: its address came from the public form and nobody has checked it. Neither is a booking
 * whose status does not fit its payments: office set it by hand and has to check it.
 */
class PaymentReminders
{
    /** At most this many reminders in one daily round. */
    public const MAX_PER_RUN = 200;

    /** Not twice by hand for the same term within this many minutes (double click, two tabs). */
    private const MANUAL_GAP_MINUTES = 10;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly OnlinePayments $online,
        private readonly PaymentOverview $overview,
        private readonly PersonDirectory $persons,
        private readonly TripDirectory $trips,
        private readonly AuditLog $audit,
    ) {}

    /** Whether mail can be sent at all (the reminder is not even recorded without a mail server). */
    public function canSend(): bool
    {
        return MailServer::fromSettings($this->settings)->isConfigured();
    }

    /**
     * Sends one reminder.
     *
     * @param  'handmatig'|'automatisch'  $trigger
     * @return 'ok'|'geen-mailserver'|'geannuleerd'|'geen-adres'|'onbekend'|'niets-open'|'te-snel'|'controleren'
     */
    public function send(string $bookingId, string $trigger, ?string $actorId): string
    {
        if (! $this->canSend()) {
            return 'geen-mailserver';
        }
        $prepared = DB::transaction(function () use ($bookingId, $trigger, $actorId): array|string {
            $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();
            if ($booking === null || $booking->status === BookingStatus::Cancelled) {
                return 'geannuleerd';
            }
            $person = $this->persons->summariesFor([$booking->person_id])[$booking->person_id] ?? null;
            if ($booking->anonymized_at !== null || $person === null || $person['anonymized'] || trim($person['email']) === '') {
                return 'geen-adres';
            }
            $state = $this->online->stateOf($booking);
            if (! $state['summary']->priced) {
                return 'onbekend';
            }
            if ($state['kind'] === '' || $state['amount_cents'] <= 0 || ($trigger === 'automatisch' && $state['summary']->overdue !== $state['kind'])) {
                return 'niets-open';
            }
            // The status says paid while the payments do not (office set it by hand): somebody has to look first, a
            // traveller who paid must not get a reminder.
            if ($trigger === 'automatisch' && $state['summary']->statusMismatch($booking->status) !== '') {
                return 'controleren';
            }
            // Under the lock: by hand not twice within ten minutes; automatic not within the interval after any earlier
            // attempt (also a manual one), so overlapping rounds never mail twice.
            $gap = $trigger === 'handmatig' ? self::MANUAL_GAP_MINUTES : $this->autoGapMinutes();
            $recent = PaymentReminder::query()->where('booking_id', $booking->id)->where('kind', $state['kind'])
                ->where('created_at', '>', now()->subMinutes($gap))->exists();
            if ($recent) {
                return 'te-snel';
            }
            $line = PaymentReminder::query()->create(['booking_id' => $booking->id, 'kind' => $state['kind'], 'trigger' => $trigger, 'created_by' => $actorId]);

            return ['booking' => $booking, 'state' => $state, 'person' => $person, 'line' => $line];
        });
        if (is_string($prepared)) {
            /** @var 'geannuleerd'|'geen-adres'|'onbekend'|'niets-open'|'te-snel' $prepared */
            return $prepared;
        }
        try {
            $this->queue($prepared['booking'], $prepared['state'], $prepared['person']['email'], $prepared['person']['name']);
        } catch (Throwable $failure) {
            // Nothing was handed to the queue: the line must not count as an attempt (maximum, interval).
            $prepared['line']->delete();

            throw $failure;
        }
        // After the queue accepted the mail, so the log never claims a reminder that was not sent.
        if ($actorId !== null) {
            $this->audit->record('payment.reminder_sent', $actorId, $prepared['booking'], ['trigger' => $trigger]);
        }

        return 'ok';
    }

    /**
     * The daily round. Does nothing with the switch off or without a mail server.
     *
     * @return array{sent: int, skipped: int, check: int} check: skipped because the status does not fit the payments
     */
    public function runDaily(): array
    {
        $counts = ['sent' => 0, 'skipped' => 0, 'check' => 0];
        if ($this->settings->get(PaymentSettings::REMINDER_AUTO) !== true || ! $this->canSend()) {
            return $counts;
        }
        // Every late booking, not only the first MAX_PER_RUN: skipped ones (new, maximum reached) must not fill the
        // window and starve the bookings behind them. The cap counts mails, not rows.
        $rows = $this->overview->load('te-laat', null, PaymentOverview::MAX_ROWS)['rows'];
        $history = $this->history(array_map(fn (array $row): string => $row['id'], $rows));
        $max = (int) $this->settings->get(PaymentSettings::REMINDER_MAX);
        foreach ($rows as $row) {
            if ($counts['sent'] >= self::MAX_PER_RUN) {
                break;
            }
            $kind = $row['summary']['overdue'];
            $past = $history[$row['id'].':'.$kind] ?? 0;
            if ($row['status'] === BookingStatus::New->value || $past >= $max) {
                $counts['skipped']++;

                continue;
            }
            $counts[match ($this->send($row['id'], 'automatisch', null)) {
                'ok' => 'sent',
                'controleren' => 'check',
                default => 'skipped',
            }]++;
        }

        return $counts;
    }

    /**
     * How many automatic reminders each booking and term already had (failed attempts count: a refusing address must
     * not come back every day).
     *
     * @param  list<string>  $bookingIds
     * @return array<string, int>
     */
    private function history(array $bookingIds): array
    {
        $counts = [];
        $lines = PaymentReminder::query()->whereIn('booking_id', $bookingIds)->where('trigger', 'automatisch')->get(['booking_id', 'kind']);
        foreach ($lines as $line) {
            $key = $line->booking_id.':'.$line->kind;
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        return $counts;
    }

    /** The shortest time between two automatic reminders for one term: the interval minus an hour, so a round that runs a few minutes later does not skip the day. */
    private function autoGapMinutes(): int
    {
        return (int) $this->settings->get(PaymentSettings::REMINDER_EVERY_DAYS) * 24 * 60 - 60;
    }

    /**
     * @param  array{booking: Booking, summary: PaymentSummary, kind: string, label: string, amount_cents: int}  $state
     */
    private function queue(Booking $booking, array $state, string $email, string $name): void
    {
        $summary = $state['summary'];
        $kind = $state['kind'];
        $trip = $this->trips->summariesFor([$booking->trip_id])[$booking->trip_id] ?? null;
        $due = $kind === 'aanbetaling' ? $summary->depositDueOn : $summary->balanceDueOn;
        $rows = [
            ['Referentie', $booking->reference],
            ['Reis', $trip['title'] ?? ''],
            ['Vertrek', $trip === null ? '' : MailText::date($trip['departure_date'])],
            ['Totaal', MailText::euro($summary->totalCents)],
            ['Al ontvangen', MailText::euro($summary->paidCents)],
            ['Nu te betalen ('.$state['label'].')', MailText::euro($state['amount_cents'])],
            ['Uiterlijk', $due === null ? '–' : MailText::date($due)],
        ];
        Notification::route('mail', $email)->notify(new PaymentReminderNotification(
            $booking->reference, $trip['title'] ?? '', $name, $state['label'], $summary->overdue === $kind, $rows,
            (string) $this->settings->get('booking_payment_text'), $this->online->linkFor($booking->id),
        ));
    }
}
