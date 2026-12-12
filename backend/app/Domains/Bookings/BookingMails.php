<?php

namespace App\Domains\Bookings;

use App\Domains\Mail\MailServer;
use App\Domains\Persons\PersonBlock;
use App\Domains\Settings\SettingsService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The mails after a booking from the public form, all through the queue: a notice to office (Instellingen > E-mail >
 * Meldingen), a confirmation to the traveller and, under 16, to the parent or guardian (Bevestiging aan de reiziger).
 * Nothing is sent without a configured mail server. The confirmations to the traveller and to the parent are limited per
 * address per day: the form does not prove that the visitor owns the address, so it cannot be used to flood someone's
 * mailbox. A skipped mail is logged without address or name; the booking itself stands.
 */
final class BookingMails
{
    /** At most this many confirmations (traveller or parent) per address per 24 hours. */
    public const CONFIRMATIONS_PER_ADDRESS_PER_DAY = 3;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @param  array{title: string, code: string|null, departure_date: string, price_cents: int|null, deposit_cents: int|null, extra_costs_cents: int|null}  $trip
     * @param  array{plain: array<string, string>, blocks: array<string, array<string, string>>, answers: array<string, mixed>, minor: bool}  $input
     */
    public function afterPublicBooking(Booking $booking, array $trip, array $input, string $paymentChoice): void
    {
        if (! MailServer::fromSettings($this->settings)->isConfigured()) {
            return;
        }
        $plain = $input['plain'];
        $tripRows = [
            ['Referentie', $booking->reference],
            ['Reis', $trip['title']],
            ['Reiscode', (string) $trip['code']],
            ['Vertrek', BookingMailText::date($trip['departure_date'])],
        ];

        $office = trim((string) $this->settings->get('notify_email'));
        if ($office !== '' && $this->settings->get('notify_booking') === true) {
            $travelWith = $input['answers']['travel_with'] ?? '';
            Notification::route('mail', $office)->notify(new BookingReceivedNotification($booking->reference, $trip['title'], $plain['email'], [
                ...$tripRows,
                ['Naam', trim(($plain['call_name'] !== '' ? $plain['call_name'] : $plain['first_names']).' '.$plain['last_name'])],
                ['E-mail', $plain['email']],
                ['Mobiel', $plain['mobile']],
                ['Woonplaats', $plain['city']],
                ['Reist samen met', is_string($travelWith) ? $travelWith : ''],
                ['Betaling', BookingMailText::payment($paymentChoice)],
            ]));
        }

        if ($this->settings->get('booking_confirm_enabled') !== true) {
            return;
        }
        if (self::withinDailyLimit('booking-confirm-mail', $plain['email'])) {
            Notification::route('mail', $plain['email'])->notify(new BookingConfirmationNotification(
                $booking->reference, $trip['title'], $plain['call_name'] !== '' ? $plain['call_name'] : $plain['first_names'],
                [...$tripRows, ['Betaling', BookingMailText::payment($paymentChoice)], ...self::amountRows($trip, $paymentChoice)],
                (string) $this->settings->get('booking_payment_text'),
            ));
        }

        $guardian = $input['blocks'][PersonBlock::Guardian->value] ?? [];
        $guardianEmail = mb_strtolower(trim($guardian['guardian_email'] ?? ''));
        if (! $input['minor'] || $guardianEmail === '') {
            return;
        }
        if (! self::withinDailyLimit('booking-guardian-mail', $guardianEmail)) {
            return;
        }
        Notification::route('mail', $guardianEmail)->notify(new GuardianConfirmationNotification($booking->reference, $trip['title'], [
            ['Referentie', $booking->reference],
            ['Ouder of voogd', $guardian['guardian_name'] ?? ''],
            ['Deelnemer', trim(($plain['call_name'] !== '' ? $plain['call_name'] : $plain['first_names']).' '.$plain['last_name'])],
            ['Reis', $trip['title']],
            ['Vertrek', BookingMailText::date($trip['departure_date'])],
        ]));
    }

    /**
     * Trip price, SGR guarantee, booking fee (deposit only), total, the deposit to pay now and costs on the spot.
     * Without a deposit on the trip no amount is guessed: office sends it.
     *
     * @param  array{price_cents: int|null, deposit_cents: int|null, extra_costs_cents: int|null}  $trip
     * @return list<array{0: string, 1: string}>
     */
    public static function amountRows(array $trip, string $paymentChoice): array
    {
        $fee = $paymentChoice === 'aanbetaling' ? ChargeKind::BOOKING_FEE_CENTS : 0;
        $price = $trip['price_cents'] ?? 0;
        $rows = [];
        if ($price > 0) {
            $rows[] = ['Reissom', BookingMailText::euro($price)];
        }
        $rows[] = ['SGR-garantie', BookingMailText::euro(ChargeKind::GUARANTEE_CENTS)];
        if ($fee > 0) {
            $rows[] = ['Boekingskosten', BookingMailText::euro($fee)];
        }
        if ($price > 0) {
            $rows[] = ['Totaal', BookingMailText::euro($price + ChargeKind::GUARANTEE_CENTS + $fee)];
        }
        if ($paymentChoice === 'aanbetaling') {
            $deposit = $trip['deposit_cents'] ?? 0;
            $rows[] = ['Nu te betalen (aanbetaling)', $deposit > 0 ? BookingMailText::euro($deposit) : 'het bedrag ontvang je van kantoor'];
        }
        if (($trip['extra_costs_cents'] ?? 0) > 0) {
            $rows[] = ['Bijkomende kosten (ter plaatse)', BookingMailText::euro((int) $trip['extra_costs_cents'])];
        }

        return $rows;
    }

    /**
     * Counts one confirmation to this address and says whether it may still be sent today. The key holds a hash of the
     * address, never the address itself.
     */
    private static function withinDailyLimit(string $kind, string $address): bool
    {
        $key = $kind.':'.hash('sha256', mb_strtolower(trim($address)));
        if (RateLimiter::attempt($key, self::CONFIRMATIONS_PER_ADDRESS_PER_DAY, fn (): bool => true, 86_400)) {
            return true;
        }
        Log::warning('Bevestiging van een aanmelding overgeslagen: limiet per adres per etmaal bereikt.', ['soort' => $kind]);

        return false;
    }
}
