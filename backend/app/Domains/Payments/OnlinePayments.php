<?php

namespace App\Domains\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Mail\MailServer;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Online payment of the open term of a booking through Mollie. start() reserves a line and commits it before Mollie is
 * called (no transaction stays open during the HTTP call; a second click finds the line and gets 'bezig'); refresh()
 * asks Mollie for the payment itself and registers a paid one exactly once (payments.provider_ref is unique), under the
 * lock of the booking, and moves the booking along like a manual payment.
 */
class OnlinePayments
{
    /** An open checkout of this age (minutes) is reused instead of starting a new payment. */
    private const REUSE_MINUTES = 15;

    /** A payment at the bank (pending, authorized) blocks a new one for this long (minutes). */
    private const PENDING_BLOCK_MINUTES = 24 * 60;

    private const UNKNOWN_LOOKUPS_KEY = 'mollie-unknown-lookups';

    private const UNKNOWN_LOOKUPS_PER_MINUTE = 30;

    /** A line that stays 'starting' this long (minutes) is a crashed start and no longer blocks. */
    private const STARTING_BLOCK_MINUTES = 2;

    public function __construct(
        private readonly MollieClient $mollie,
        private readonly PayLink $links,
        private readonly PaymentLedger $ledger,
        private readonly TripDirectory $trips,
        private readonly SettingsService $settings,
    ) {}

    /** Whether paying online is usable: switched on, a valid key and an https base address. */
    public function enabled(): bool
    {
        return $this->mollie->enabled() && $this->links->baseUrl() !== '';
    }

    /** The full payment link of a booking, or '' when online payment is not usable. */
    public function linkFor(string $bookingId): string
    {
        return $this->enabled() ? $this->links->baseUrl().'/betalen/'.$this->links->pathPart($bookingId) : '';
    }

    /**
     * The term that is open now and its amount: the overdue term first, then the deposit while it is open, then the
     * rest. Kind '' and amount 0 when nothing is open or the trip price is not known yet. `label` is the term as the traveller knows it: whoever pays
     * everything at once gets 'totaalbedrag', never 'aanbetaling' (the stored kind stays the same).
     *
     * @return array{booking: Booking, summary: PaymentSummary, kind: string, label: string, amount_cents: int}
     */
    public function stateOf(Booking $booking): array
    {
        $summary = $this->ledger->summary($booking, $this->ledger->lines($booking));
        $kind = $summary->overdue !== '' ? $summary->overdue : ($summary->depositOpenCents() > 0 ? 'aanbetaling' : ($summary->priced && $summary->balanceCents() > 0 ? 'restant' : ''));
        $amount = match ($kind) {
            'aanbetaling' => $summary->depositOpenCents(),
            'restant' => $summary->balanceCents(),
            default => 0,
        };

        $atOnce = ($kind === 'aanbetaling' && $booking->payment_choice === 'totaal') || ($kind === 'restant' && $summary->paidCents === 0);

        return ['booking' => $booking, 'summary' => $summary, 'kind' => $kind, 'label' => $atOnce ? 'totaalbedrag' : $kind, 'amount_cents' => $amount];
    }

    /**
     * Why the booking cannot pay online: 'geannuleerd', 'onbekend' (the price is not known yet) or 'niets-open';
     * '' when it can.
     *
     * @param  array{booking: Booking, summary: PaymentSummary, amount_cents: int}  $state
     * @return ''|'geannuleerd'|'onbekend'|'niets-open'
     */
    public function blockedReason(array $state): string
    {
        if ($state['booking']->status === BookingStatus::Cancelled || $state['booking']->anonymized_at !== null) {
            return 'geannuleerd';
        }

        if (! $state['summary']->priced) {
            return 'onbekend';
        }

        return $state['amount_cents'] > 0 ? '' : 'niets-open';
    }

    /**
     * Starts a payment for the open term.
     *
     * @return array{status: 'ok', checkout_url: string}|array{status: 'uit'|'weg'|'geannuleerd'|'onbekend'|'niets-open'|'bezig'|'mislukt'}
     */
    public function start(string $bookingId): array
    {
        if (! $this->enabled()) {
            return ['status' => 'uit'];
        }
        $reserved = DB::transaction(fn (): array => $this->reserve($bookingId));
        if ($reserved['status'] !== 'reserved') {
            return $reserved;
        }
        $line = $reserved['line'];
        $base = $this->links->baseUrl();
        try {
            $created = $this->mollie->createPayment(
                $line->amount_cents,
                $reserved['reference'].' '.$reserved['label'].' '.$reserved['title'],
                $base.'/betalen/'.$this->links->pathPart($bookingId).'/klaar',
                $base.'/api/public/betalen/webhook',
                $bookingId,
                $line->kind,
                $line->id,
            );
        } catch (MollieException $exception) {
            // Only a plain refusal (4xx) means Mollie created nothing. After a time-out, a server error or an odd answer
            // the payment may exist: the line stays 'starting' (it stops blocking after a few minutes) and the webhook
            // links it through the line id in the metadata.
            if (str_starts_with($exception->reason, 'http_4')) {
                $line->forceFill(['status' => OnlinePaymentStatus::Failed])->save();
            }
            Log::warning('Mollie: betaling starten mislukt ('.$exception->reason.').', ['booking_id' => $bookingId]);

            return ['status' => 'mislukt'];
        }
        $line->forceFill(['provider_ref' => $created['id'], 'checkout_url' => $created['checkout_url'], 'status' => OnlinePaymentStatus::Open])->save();

        return ['status' => 'ok', 'checkout_url' => $created['checkout_url']];
    }

    /**
     * Under the lock of the booking: checks, reuse of an open checkout, or a new 'starting' line.
     *
     * @return array{status: 'weg'|'geannuleerd'|'onbekend'|'niets-open'|'bezig'}|array{status: 'reserved', line: OnlinePayment, label: string, reference: string, title: string}|array{status: 'ok', checkout_url: string}
     */
    private function reserve(string $bookingId): array
    {
        $booking = Booking::query()->whereKey($bookingId)->lockForUpdate()->first();
        if ($booking === null) {
            return ['status' => 'weg'];
        }
        $state = $this->stateOf($booking);
        $blocked = $this->blockedReason($state);
        if ($blocked !== '') {
            return ['status' => $blocked];
        }
        $lines = OnlinePayment::query()->where('booking_id', $booking->id)->orderByDesc('created_at')->get();
        $busy = $lines->first(fn (OnlinePayment $line): bool => match ($line->status) {
            OnlinePaymentStatus::Pending, OnlinePaymentStatus::Authorized => $line->created_at->greaterThan(now()->subMinutes(self::PENDING_BLOCK_MINUTES)),
            OnlinePaymentStatus::Starting => $line->created_at->greaterThan(now()->subMinutes(self::STARTING_BLOCK_MINUTES)),
            default => false,
        });
        if ($busy !== null) {
            return ['status' => 'bezig'];
        }
        $open = $lines->first(fn (OnlinePayment $line): bool => $line->status === OnlinePaymentStatus::Open && $line->kind === $state['kind']
            && $line->amount_cents === $state['amount_cents'] && $line->checkout_url !== ''
            && $line->created_at->greaterThan(now()->subMinutes(self::REUSE_MINUTES)));
        if ($open !== null) {
            return ['status' => 'ok', 'checkout_url' => $open->checkout_url];
        }
        $trip = $this->trips->summariesFor([$booking->trip_id])[$booking->trip_id] ?? null;
        $line = OnlinePayment::query()->create([
            'booking_id' => $booking->id,
            'kind' => $state['kind'],
            'amount_cents' => $state['amount_cents'],
            'status' => OnlinePaymentStatus::Starting,
        ]);

        return ['status' => 'reserved', 'line' => $line, 'label' => $state['label'], 'reference' => $booking->reference, 'title' => $trip['title'] ?? ''];
    }

    /**
     * Processes the current state of a payment (after the webhook or when the traveller returns): updates the line and
     * registers a paid payment exactly once, under the lock of the booking. Only what fits our own line is trusted:
     * the same id, booking and amount.
     *
     * @return array{status: 'onbekend'|'afwijkend'|'mislukt'}|array{status: 'ok', state: OnlinePaymentStatus, moved_to: BookingStatus|null}
     */
    public function refresh(string $providerRef): array
    {
        if (preg_match(MollieClient::ID_PATTERN, $providerRef) !== 1) {
            return ['status' => 'onbekend'];
        }
        $line = OnlinePayment::query()->where('provider_ref', $providerRef)->first();
        // An id Mollie just said it does not know is not asked again for a minute: the webhook is public and must not be
        // a pass-through to Mollie's quota.
        $unknownKey = 'mollie-unknown:'.$providerRef;
        if ($line === null) {
            // Also one ceiling for all unknown ids together: new ids never hit the cache. Real unknown ids (a payment lost in
            // a time-out) are rare, so thirty lookups a minute is plenty.
            if (Cache::has($unknownKey)) {
                return ['status' => 'onbekend'];
            }
            // At the ceiling: answer 'mislukt' (503), not 'onbekend' (200), so Mollie tries again later and a real payment
            // lost in a time-out is not dropped because someone keeps the counter full.
            if (RateLimiter::tooManyAttempts(self::UNKNOWN_LOOKUPS_KEY, self::UNKNOWN_LOOKUPS_PER_MINUTE)) {
                return ['status' => 'mislukt'];
            }
            RateLimiter::hit(self::UNKNOWN_LOOKUPS_KEY, 60);
        }
        try {
            $remote = $this->mollie->getPayment($providerRef);
        } catch (MollieException $exception) {
            Log::warning('Mollie: betaling opvragen mislukt ('.$exception->reason.').', ['booking_id' => $line?->booking_id]);

            if ($line === null && str_starts_with($exception->reason, 'http_4')) {
                Cache::put($unknownKey, true, 60);
            }

            return ['status' => $line === null && $exception->reason !== 'network' && ! str_starts_with($exception->reason, 'http_5') ? 'onbekend' : 'mislukt'];
        }
        if ($line === null) {
            // A payment Mollie created but we never saw the answer of (time-out, failed save): link it by the line id we sent.
            $line = $this->adopt($remote);
            if ($line === null) {
                return ['status' => 'onbekend'];
            }
        }
        if ($remote->id !== $providerRef || $remote->bookingId !== $line->booking_id || $remote->amountCents !== $line->amount_cents) {
            Log::warning('Mollie: betaling wijkt af van wat de site heeft aangemaakt; niet geregistreerd.', ['booking_id' => $line->booking_id]);

            return ['status' => 'afwijkend'];
        }
        $state = OnlinePaymentStatus::fromMollie($remote->status);

        return DB::transaction(function () use ($line, $state, $remote, $providerRef): array {
            $booking = Booking::query()->whereKey($line->booking_id)->lockForUpdate()->first();
            $current = OnlinePayment::query()->whereKey($line->id)->lockForUpdate()->firstOrFail();
            $paidAt = $state === OnlinePaymentStatus::Paid ? ($remote->paidAt !== null ? CarbonImmutable::parse($remote->paidAt) : now()->toImmutable()) : null;
            // A paid state is never set back by an older answer (webhook and return page at the same time).
            if ($current->status !== OnlinePaymentStatus::Paid) {
                $current->forceFill(['status' => $state, 'paid_at' => $paidAt])->save();
            }
            if ($state !== OnlinePaymentStatus::Paid || $booking === null) {
                return ['status' => 'ok', 'state' => $state, 'moved_to' => null];
            }
            $inserted = Payment::query()->insertOrIgnore([[
                'id' => (string) Str::uuid7(),
                'booking_id' => $booking->id,
                'amount_cents' => $current->amount_cents,
                'method' => PaymentMethod::Ideal->value,
                'received_on' => $paidAt->setTimezone('Europe/Amsterdam')->format('Y-m-d'),
                'note' => 'Online betaald via Mollie',
                'provider_ref' => $providerRef,
                'created_at' => now(),
            ]]);
            if ($inserted === 0) {
                return ['status' => 'ok', 'state' => $state, 'moved_to' => null];
            }
            if ($booking->status === BookingStatus::Cancelled) {
                $this->paidAfterCancelling($booking, $current->amount_cents);

                return ['status' => 'ok', 'state' => $state, 'moved_to' => null];
            }
            $moved = $this->ledger->advance($booking, null, 'Automatisch na een online betaling van '.Money::format($current->amount_cents).'.');

            return ['status' => 'ok', 'state' => $state, 'moved_to' => $moved];
        });
    }

    /**
     * The traveller still had the payment page open when office cancelled: the money is registered, and office hears
     * about it (history, and a mail to the notice address when there is one). The booking also stays in the view
     * "Geannuleerd met betaling" until it is settled.
     */
    private function paidAfterCancelling(Booking $booking, int $amountCents): void
    {
        $amount = Money::format($amountCents);
        $booking->events()->create(['from_status' => null, 'to_status' => null, 'actor_id' => null,
            'note' => 'Online betaling van '.$amount.' ontvangen na het annuleren. Betaal het bedrag terug of verreken het.']);
        $office = trim((string) $this->settings->get('notify_email'));
        if ($office !== '' && MailServer::fromSettings($this->settings)->isConfigured()) {
            Notification::route('mail', $office)->notify((new PaidAfterCancellingNotification($booking->reference, $amount))->afterCommit());
        }
    }

    /**
     * The line that started a payment Mollie reports but we have no id for yet: found by the line id in the metadata,
     * only while the line has no id and has the same booking and amount (a different amount is logged). The id is stored; null when nothing fits.
     */
    private function adopt(MolliePayment $remote): ?OnlinePayment
    {
        if ($remote->lineId === null || $remote->bookingId === null || preg_match('/^[0-9a-f-]{36}$/', $remote->lineId) !== 1) {
            return null;
        }
        $line = OnlinePayment::query()->whereKey($remote->lineId)->where('booking_id', $remote->bookingId)->whereNull('provider_ref')->first();
        if ($line === null) {
            return null;
        }
        if ($line->amount_cents !== $remote->amountCents) {
            // Money at Mollie that we cannot register: leave a trace (ids and amounts only) so office can handle it by hand.
            Log::warning('Mollie: betaling bij een regel zonder passend bedrag; niet geregistreerd, controleer in Mollie.', [
                'line_id' => $line->id, 'booking_id' => $line->booking_id, 'line_cents' => $line->amount_cents, 'mollie_cents' => $remote->amountCents,
            ]);

            return null;
        }
        $line->forceFill(['provider_ref' => $remote->id])->save();

        return $line;
    }

    /**
     * The online payments of a booking, newest first.
     *
     * @return Collection<int, OnlinePayment>
     */
    public function listFor(Booking $booking): Collection
    {
        return OnlinePayment::query()->where('booking_id', $booking->id)->where('status', '!=', OnlinePaymentStatus::Starting->value)
            ->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get();
    }

    /** The newest online payment of a booking (for the return page). */
    public function latestFor(string $bookingId): ?OnlinePayment
    {
        return OnlinePayment::query()->where('booking_id', $bookingId)->whereNotNull('provider_ref')->orderByDesc('created_at')->orderByDesc('id')->first();
    }
}
