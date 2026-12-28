<?php

namespace Tests\Feature\Payments;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Payments\OnlinePayment;
use App\Domains\Payments\OnlinePaymentStatus;
use App\Domains\Payments\PaidAfterCancellingNotification;
use App\Domains\Payments\PayLink;
use App\Domains\Payments\Payment;
use App\Domains\Payments\PaymentSettings;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Feature\Mail\ConfiguresMail;

/**
 * Online payment through Mollie (2.B7): the payment link, the public page, starting a payment (reuse, blocks,
 * failures), the webhook and the return page (registered exactly once, mismatch refused), and the panel data.
 */
class OnlinePaymentsTest extends BookingsTestCase
{
    use ConfiguresMail;

    private const MOLLIE_TEST_KEY = 'test_abcdefghijklmnopqrstuvwxyz123456';

    private const REF = 'tr_WDqYK6vllg';

    private int $trips = 0;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('pay-start');
        RateLimiter::clear('mollie-unknown-lookups');
    }

    /**
     * Fresh fakes each time: Http::fake() adds to the earlier ones and the first match wins.
     *
     * @param  array<string, mixed>|null  $stubs
     */
    private function fake(?array $stubs = null): void
    {
        Http::swap(new HttpFactory);
        Http::fake($stubs);
    }

    private function enableMollie(bool $on = true): void
    {
        $group = app(SettingsRegistry::class)->group('betalingen');
        $this->assertNotNull($group);
        $section = $group->section('online');
        $this->assertNotNull($section);
        app(SettingsService::class)->update($group, $section, [PaymentSettings::MOLLIE_ENABLED => $on, PaymentSettings::MOLLIE_KEY => self::MOLLIE_TEST_KEY], null);
    }

    /**
     * A confirmed booking: reis € 1.295, SGR € 5, boekingskosten € 15; deposit € 250 (so € 270 now, € 1.315 in total).
     */
    private function payable(BookingStatus $status = BookingStatus::Confirmed): Booking
    {
        $booking = $this->booking($this->trip('Reis '.++$this->trips, '2027-07-01'), null, $status);
        $booking->forceFill(['price_cents' => 129500, 'deposit_cents' => 25000])->save();
        foreach ([['reissom', 129500], ['sgr', 500], ['boekingskosten', 1500]] as [$kind, $amount]) {
            $booking->charges()->create(['kind' => $kind, 'amount_cents' => $amount]);
        }
        RateLimiter::clear('pay-start:'.$booking->id);

        return $booking;
    }

    private function link(Booking $booking): string
    {
        return app(PayLink::class)->pathPart($booking->id);
    }

    private function fakeCreate(): void
    {
        $this->fake(['api.mollie.com/v2/payments' => Http::response([
            'id' => self::REF, 'status' => 'open',
            '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/select-method/WDqYK6vllg']],
        ], 201)]);
    }

    private function fakeGet(string $status, int $amount = 27000, ?string $bookingId = null, string $paidAt = '2027-01-05T10:00:00+00:00'): void
    {
        $this->fake(['api.mollie.com/v2/payments/*' => Http::response([
            'id' => self::REF, 'status' => $status,
            'amount' => ['currency' => 'EUR', 'value' => number_format($amount / 100, 2, '.', '')],
            'paidAt' => $status === 'paid' ? $paidAt : null,
            'metadata' => ['bookingId' => $bookingId],
        ])]);
    }

    private function startedLine(Booking $booking, OnlinePaymentStatus $status = OnlinePaymentStatus::Open, int $amount = 27000): OnlinePayment
    {
        return OnlinePayment::query()->create(['booking_id' => $booking->id, 'provider_ref' => self::REF, 'kind' => 'aanbetaling',
            'amount_cents' => $amount, 'status' => $status, 'checkout_url' => 'https://www.mollie.com/checkout/x']);
    }

    public function test_a_wrong_or_tampered_link_is_a_plain_404(): void
    {
        $booking = $this->payable();
        $this->getJson('/api/public/betalen/'.$booking->id.'.'.str_repeat('a', 22))->assertNotFound();
        $this->getJson('/api/public/betalen/niet-een-link')->assertNotFound();
        $other = $this->payable();
        $token = substr($this->link($other), -22);
        $this->getJson('/api/public/betalen/'.$booking->id.'.'.$token)->assertNotFound();
    }

    public function test_the_page_shows_the_open_term_without_personal_data(): void
    {
        $booking = $this->payable();
        $this->enableMollie();

        $response = $this->getJson('/api/public/betalen/'.$this->link($booking))->assertOk()
            ->assertJsonPath('data.reference', $booking->reference)
            ->assertJsonPath('data.kind', 'aanbetaling')
            ->assertJsonPath('data.amount_cents', 27000)
            ->assertJsonPath('data.can_pay', true);
        $this->assertStringNotContainsString('example.com', (string) $response->getContent());
    }

    public function test_without_a_trip_price_the_page_says_the_amount_follows(): void
    {
        $booking = $this->payable();
        $booking->charges()->where('kind', 'reissom')->delete();
        $this->enableMollie();
        $this->fake();

        $this->getJson('/api/public/betalen/'.$this->link($booking))->assertOk()
            ->assertJsonPath('data.amount_cents', 0)
            ->assertJsonPath('data.can_pay', false)
            ->assertJsonPath('data.message', 'Het bedrag voor deze aanmelding is nog niet vastgesteld. Je ontvangt het van ons.');
        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(409);
        Http::assertNothingSent();

        // Office adds the price as an extra amount: now the deposit is asked.
        $booking->charges()->create(['kind' => 'overig', 'amount_cents' => 129500, 'description' => 'Reissom']);
        $this->getJson('/api/public/betalen/'.$this->link($booking))->assertOk()->assertJsonPath('data.amount_cents', 27000);
    }

    public function test_the_page_says_so_when_online_payment_is_off(): void
    {
        $booking = $this->payable();

        $this->getJson('/api/public/betalen/'.$this->link($booking))->assertOk()
            ->assertJsonPath('data.can_pay', false)
            ->assertJsonPath('data.message', fn (string $message): bool => str_contains($message, 'niet beschikbaar'));
        $this->fake();
        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_the_page_of_a_cancelled_booking_shows_only_the_message(): void
    {
        $booking = $this->payable(BookingStatus::Cancelled);
        $this->enableMollie();

        $this->getJson('/api/public/betalen/'.$this->link($booking))->assertOk()
            ->assertJsonPath('data.kind', '')->assertJsonPath('data.amount_cents', 0)->assertJsonPath('data.due_on', null)
            ->assertJsonPath('data.trip_title', '')->assertJsonPath('data.can_pay', false)
            ->assertJsonPath('data.message', fn (string $message): bool => str_contains($message, 'niet (meer) online betaald'));
    }

    public function test_a_payment_after_cancelling_is_registered_and_office_hears_about_it(): void
    {
        Notification::fake();
        $this->configureMailServer();
        $this->saveMailSettings('meldingen', ['notify_email' => 'kantoor@example.com']);
        $booking = $this->payable(BookingStatus::Cancelled);
        $this->enableMollie();
        $this->startedLine($booking);
        $this->fakeGet('paid', bookingId: $booking->id);

        $this->postJson('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();
        $this->postJson('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();

        $this->assertSame(1, Payment::query()->where('booking_id', $booking->id)->count());
        $this->assertSame(BookingStatus::Cancelled, $booking->refresh()->status);
        $this->assertStringContainsString('na het annuleren', $booking->events()->sole()->note);
        Notification::assertSentTimes(PaidAfterCancellingNotification::class, 1);
        Notification::assertSentTo(new AnonymousNotifiable, PaidAfterCancellingNotification::class,
            fn (PaidAfterCancellingNotification $mail, array $channels, AnonymousNotifiable $to): bool => str_contains((string) $mail->toMail($to)->subject, $booking->reference));
    }

    public function test_starting_creates_a_line_and_reuses_the_open_checkout(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->fakeCreate();

        $first = $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertOk()
            ->assertJsonPath('data.checkout_url', 'https://www.mollie.com/checkout/select-method/WDqYK6vllg');
        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertOk()
            ->assertJsonPath('data.checkout_url', $first->json('data.checkout_url'));

        Http::assertSentCount(1);
        $lineId = OnlinePayment::query()->where('booking_id', $booking->id)->value('id');
        Http::assertSent(function (HttpRequest $request) use ($booking, $lineId): bool {
            $body = $request->data();

            return $request->hasHeader('Authorization', 'Bearer '.self::MOLLIE_TEST_KEY)
                && $body['amount'] === ['currency' => 'EUR', 'value' => '270.00']
                && $body['metadata'] === ['bookingId' => $booking->id, 'kind' => 'aanbetaling', 'lineId' => $lineId]
                && is_string($body['webhookUrl']) && str_contains($body['webhookUrl'], '/api/public/betalen/webhook')
                && ! str_contains((string) json_encode($body), 'example.com');
        });
        $line = OnlinePayment::query()->where('booking_id', $booking->id)->sole();
        $this->assertSame(self::REF, $line->provider_ref);
        $this->assertSame(OnlinePaymentStatus::Open, $line->status);
    }

    public function test_a_payment_at_the_bank_blocks_a_new_start(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->startedLine($booking, OnlinePaymentStatus::Pending);
        $this->fake();

        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_a_fresh_starting_line_blocks_a_double_click_but_an_old_one_does_not(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $line = OnlinePayment::query()->create(['booking_id' => $booking->id, 'kind' => 'aanbetaling', 'amount_cents' => 27000]);
        $this->fake();
        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(409);

        $line->forceFill(['created_at' => now()->subMinutes(10)])->save();
        $this->fakeCreate();
        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertOk();
    }

    public function test_a_cancelled_or_settled_booking_cannot_pay(): void
    {
        $this->enableMollie();
        $this->fake();
        $cancelled = $this->payable(BookingStatus::Cancelled);
        $this->postJson('/api/public/betalen/'.$this->link($cancelled).'/start')->assertStatus(409);

        $settled = $this->payable();
        Payment::query()->create(['booking_id' => $settled->id, 'amount_cents' => 131500, 'method' => 'bank', 'received_on' => '2027-01-02']);
        $this->postJson('/api/public/betalen/'.$this->link($settled).'/start')->assertStatus(409);
        Http::assertNothingSent();
    }

    public function test_a_failing_mollie_answers_502_and_the_traveller_can_try_again(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->fake(['api.mollie.com/v2/payments' => Http::response(['detail' => 'secret'], 422)]);

        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(502);
        $this->assertSame(OnlinePaymentStatus::Failed, OnlinePayment::query()->where('booking_id', $booking->id)->sole()->status);

        $this->fakeCreate();
        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertOk();
    }

    public function test_an_unknown_id_is_asked_once_a_minute_and_a_failing_lookup_asks_for_a_retry(): void
    {
        $this->enableMollie();
        $this->fake(['api.mollie.com/*' => Http::response([], 404)]);
        $this->post('/api/public/betalen/webhook', ['id' => 'tr_unknownid2'])->assertOk();
        $this->post('/api/public/betalen/webhook', ['id' => 'tr_unknownid2'])->assertOk();
        Http::assertSentCount(1);

        $this->fake(['api.mollie.com/*' => Http::response([], 503)]);
        $this->post('/api/public/betalen/webhook', ['id' => 'tr_unknownid3'])->assertStatus(503);
        $this->fake(['api.mollie.com/*' => fn () => throw new ConnectionException('timeout')]);
        $this->post('/api/public/betalen/webhook', ['id' => 'tr_unknownid4'])->assertStatus(503);
    }

    public function test_new_unknown_ids_stop_reaching_mollie_after_thirty_a_minute_and_mollie_is_told_to_retry(): void
    {
        $this->enableMollie();
        RateLimiter::clear('mollie-unknown-lookups');
        $this->fake(['api.mollie.com/*' => Http::response([], 404)]);
        foreach (range(1, 30) as $number) {
            $this->post('/api/public/betalen/webhook', ['id' => 'tr_fresh'.$number.'abc'])->assertOk();
        }
        // At the ceiling Mollie gets a 503 and tries again later, so a payment lost in a time-out is not dropped.
        $this->post('/api/public/betalen/webhook', ['id' => 'tr_fresh31abc'])->assertStatus(503);
        Http::assertSentCount(30);
        RateLimiter::clear('mollie-unknown-lookups');
    }

    public function test_a_payment_with_another_amount_is_not_linked_to_the_line(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $line = OnlinePayment::query()->create(['booking_id' => $booking->id, 'kind' => 'aanbetaling', 'amount_cents' => 27000]);
        $this->fake(['api.mollie.com/v2/payments/*' => Http::response([
            'id' => self::REF, 'status' => 'paid', 'amount' => ['currency' => 'EUR', 'value' => '10.00'],
            'metadata' => ['bookingId' => $booking->id, 'lineId' => $line->id],
        ])]);

        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();

        $this->assertNull($line->refresh()->provider_ref);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_server_error_or_time_out_leaves_the_line_starting_and_a_second_start_waits(): void
    {
        $this->enableMollie();
        foreach ([Http::response([], 500), fn () => throw new ConnectionException('timeout')] as $answer) {
            $booking = $this->payable();
            $this->fake(['api.mollie.com/v2/payments' => $answer]);

            $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(502);
            $this->assertSame(OnlinePaymentStatus::Starting, OnlinePayment::query()->where('booking_id', $booking->id)->sole()->status);
            $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(409);
            $this->assertSame(1, OnlinePayment::query()->where('booking_id', $booking->id)->count());
        }
    }

    public function test_a_payment_lost_in_a_time_out_is_linked_by_the_line_id_when_it_is_paid(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->fake(['api.mollie.com/v2/payments' => fn () => throw new ConnectionException('timeout')]);

        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(502);
        $line = OnlinePayment::query()->where('booking_id', $booking->id)->sole();
        $this->assertSame(OnlinePaymentStatus::Starting, $line->status);
        $this->assertNull($line->provider_ref);

        $this->fake(['api.mollie.com/v2/payments/*' => Http::response([
            'id' => self::REF, 'status' => 'paid', 'amount' => ['currency' => 'EUR', 'value' => '270.00'],
            'paidAt' => '2027-01-05T10:00:00+00:00', 'metadata' => ['bookingId' => $booking->id, 'lineId' => $line->id],
        ])]);
        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();

        $this->assertSame(self::REF, $line->refresh()->provider_ref);
        $this->assertSame(OnlinePaymentStatus::Paid, $line->status);
        $this->assertSame(1, Payment::query()->where('booking_id', $booking->id)->count());
    }

    public function test_a_line_id_of_another_booking_is_not_adopted(): void
    {
        $booking = $this->payable();
        $other = $this->payable();
        $this->enableMollie();
        $line = OnlinePayment::query()->create(['booking_id' => $other->id, 'kind' => 'aanbetaling', 'amount_cents' => 27000]);
        $this->fake(['api.mollie.com/v2/payments/*' => Http::response([
            'id' => self::REF, 'status' => 'paid', 'amount' => ['currency' => 'EUR', 'value' => '270.00'],
            'metadata' => ['bookingId' => $booking->id, 'lineId' => $line->id],
        ])]);

        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();

        $this->assertNull($line->refresh()->provider_ref);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_a_checkout_address_outside_mollie_is_refused(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->fake(['api.mollie.com/v2/payments' => Http::response([
            'id' => self::REF, '_links' => ['checkout' => ['href' => 'https://mollie.com.evil.example/pay']],
        ], 201)]);

        $this->postJson('/api/public/betalen/'.$this->link($booking).'/start')->assertStatus(502);
    }

    public function test_the_webhook_registers_a_paid_payment_once_and_moves_the_booking(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->startedLine($booking);
        $this->fakeGet('paid', 27000, $booking->id);

        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();
        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();

        $payment = Payment::query()->where('booking_id', $booking->id)->sole();
        $this->assertSame(27000, $payment->amount_cents);
        $this->assertSame('ideal', $payment->method->value);
        $this->assertSame(self::REF, $payment->provider_ref);
        $this->assertNull($payment->created_by);
        $this->assertSame('2027-01-05', $payment->received_on->format('Y-m-d'));
        $this->assertSame(BookingStatus::DepositPaid, $booking->refresh()->status);
        $event = $booking->events()->latest('created_at')->first();
        $this->assertNotNull($event);
        $this->assertNull($event->actor_id);
        $line = OnlinePayment::query()->where('booking_id', $booking->id)->sole();
        $this->assertSame(OnlinePaymentStatus::Paid, $line->status);
        $this->assertNotNull($line->paid_at);
    }

    public function test_a_payment_that_does_not_match_our_line_is_not_registered(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->startedLine($booking);

        $this->fakeGet('paid', 1000, $booking->id);
        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();
        $this->fakeGet('paid', 27000, $this->payable()->id);
        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(OnlinePaymentStatus::Open, OnlinePayment::query()->where('booking_id', $booking->id)->sole()->status);
    }

    public function test_the_webhook_ignores_unknown_ids_and_asks_for_a_retry_when_mollie_is_down(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->fake(['api.mollie.com/*' => Http::response(['status' => 404], 404)]);
        $this->post('/api/public/betalen/webhook', ['id' => 'tr_unknownid1'])->assertOk();
        $this->post('/api/public/betalen/webhook', ['id' => '../../etc'])->assertOk();
        $this->post('/api/public/betalen/webhook')->assertOk();
        Http::assertSentCount(1);

        $this->startedLine($booking);
        $this->fake(['api.mollie.com/*' => Http::response([], 503)]);
        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertStatus(503);
    }

    public function test_a_canceled_payment_is_noted_and_registers_nothing(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->startedLine($booking);
        $this->fakeGet('canceled', 27000, $booking->id);

        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();

        $this->assertSame(0, Payment::query()->count());
        $this->assertSame(OnlinePaymentStatus::Canceled, OnlinePayment::query()->where('booking_id', $booking->id)->sole()->status);
    }

    public function test_the_return_page_asks_mollie_itself_and_a_paid_line_is_never_set_back(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->startedLine($booking);
        $this->fakeGet('paid', 27000, $booking->id);

        $this->getJson('/api/public/betalen/'.$this->link($booking).'/status')->assertOk()
            ->assertJsonPath('data.state', 'paid')->assertJsonPath('data.retry', false);
        $this->assertSame(1, Payment::query()->count());

        $this->fakeGet('open', 27000, $booking->id);
        $this->post('/api/public/betalen/webhook', ['id' => self::REF])->assertOk();
        $this->assertSame(OnlinePaymentStatus::Paid, OnlinePayment::query()->where('booking_id', $booking->id)->sole()->status);
    }

    public function test_the_return_page_offers_a_retry_after_an_abort(): void
    {
        $booking = $this->payable();
        $this->enableMollie();
        $this->startedLine($booking);
        $this->fakeGet('canceled', 27000, $booking->id);

        $this->getJson('/api/public/betalen/'.$this->link($booking).'/status')->assertOk()->assertJsonPath('data.retry', true);
    }

    public function test_the_payment_page_of_office_shows_the_link_and_the_online_lines(): void
    {
        $booking = $this->payable();
        $accountant = User::factory()->role(Role::Accounting)->create();
        $this->startedLine($booking, OnlinePaymentStatus::Pending);

        $off = $this->actingAs($accountant)->withHeaders(self::SPA_ORIGIN)->getJson('/api/betalingen/'.$booking->id)->assertOk();
        $this->assertFalse($off->json('data.online.enabled'));
        $this->assertSame('', $off->json('data.online.pay_link'));
        $this->assertSame('pending', $off->json('data.online.payments.0.status'));

        $this->enableMollie();
        $on = $this->actingAs($accountant)->withHeaders(self::SPA_ORIGIN)->getJson('/api/betalingen/'.$booking->id)->assertOk();
        $this->assertTrue($on->json('data.online.enabled'));
        $this->assertSame('https://www.avantareizen.nl/betalen/'.$this->link($booking), $on->json('data.online.pay_link'));
    }

    public function test_the_mollie_key_is_validated_and_never_shown(): void
    {
        $group = app(SettingsRegistry::class)->group('betalingen');
        $this->assertNotNull($group);
        $admin = User::factory()->role(Role::Administrator)->create();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/instellingen/betalingen/online', ['values' => [PaymentSettings::MOLLIE_KEY => 'niet-een-sleutel']])
            ->assertStatus(422);
    }
}
