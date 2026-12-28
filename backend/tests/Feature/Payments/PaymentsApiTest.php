<?php

namespace Tests\Feature\Payments;

use App\Domains\Audit\AuditEntry;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Payments\Payment;
use App\Domains\Payments\PaymentPositions;
use App\Domains\Trips\Trip;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Support\ApiContract;

/**
 * Payments over the API: rights, the page of one booking, registering a payment (version check, status step, audit),
 * adding and removing amounts, the overview with its views and the Excel export.
 */
class PaymentsApiTest extends BookingsTestCase
{
    private const URL = '/api/betalingen';

    private int $trips = 0;

    private function accountant(): User
    {
        return User::factory()->role(Role::Accounting)->create();
    }

    /**
     * A confirmed booking with the lines of a trip of € 1.315 (price, SGR and booking fee), deposit € 250.
     */
    private function bookingWithLines(?Trip $trip = null, BookingStatus $status = BookingStatus::Confirmed): Booking
    {
        $booking = $this->booking($trip ?? $this->trip('Reis '.++$this->trips, '2027-07-01'), null, $status);
        $booking->forceFill(['price_cents' => 129500, 'deposit_cents' => 25000])->save();
        foreach ([['reissom', 129500], ['sgr', 500], ['boekingskosten', 1500]] as [$kind, $amount]) {
            $booking->charges()->create(['kind' => $kind, 'amount_cents' => $amount]);
        }

        return $booking;
    }

    private function version(Booking $booking): string
    {
        $version = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.$booking->id)->json('data.version');
        $this->assertIsString($version);

        return $version;
    }

    /**
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function payment(Booking $booking, array $override = []): array
    {
        return $override + ['amount_cents' => 27000, 'method' => 'bank', 'received_on' => now('Europe/Amsterdam')->format('Y-m-d'), 'note' => 'Eerste termijn', 'version' => $this->version($booking)];
    }

    public function test_rights(): void
    {
        $booking = $this->bookingWithLines();
        $this->withHeaders(self::SPA_ORIGIN)->getJson(self::URL)->assertUnauthorized();
        foreach ([Role::Editor, Role::TripLeader] as $role) {
            $as = $this->actingAs(User::factory()->role($role)->create())->withHeaders(self::SPA_ORIGIN);
            $as->getJson(self::URL)->assertForbidden();
            $as->getJson(self::URL.'/overzicht.xlsx')->assertForbidden();
            $as->getJson(self::URL.'/'.$booking->id)->assertForbidden();
            $as->postJson(self::URL.'/'.$booking->id.'/betalingen', [])->assertForbidden();
            $as->postJson(self::URL.'/'.$booking->id.'/bedragen', [])->assertForbidden();
        }
        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL.'/'.fake()->uuid())->assertNotFound();
        $as->getJson(self::URL)->assertOk();
    }

    public function test_the_page_of_a_booking(): void
    {
        $booking = $this->bookingWithLines();
        $response = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/'.$booking->id)->assertOk()
            ->assertJsonPath('data.summary.total_cents', 131500)
            ->assertJsonPath('data.summary.deposit_required_cents', 27000)
            ->assertJsonPath('data.summary.state', 'open')
            ->assertJsonPath('data.payments', [])
            ->assertJsonPath('data.status_warning', '');
        $this->assertCount(3, (array) $response->json('data.charges'));
        $payment = $this->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking))->assertCreated();
        ApiContract::assertMatches($payment, 'payments.show');
    }

    public function test_a_payment_is_registered_and_moves_the_status_along(): void
    {
        $booking = $this->bookingWithLines();
        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);

        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking))->assertCreated()
            ->assertJsonPath('data.summary.state', 'aanbetaald')->assertJsonPath('data.booking.status', 'aanbetaald')
            ->assertJsonPath('data.payments.0.note', 'Eerste termijn');
        $this->assertSame(BookingStatus::DepositPaid, $booking->refresh()->status);
        $this->assertSame('Automatisch na een betaling van € 270,00.', $booking->events()->orderByDesc('created_at')->orderByDesc('id')->first()?->note);

        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking, ['amount_cents' => 104500, 'method' => 'ideal']))->assertCreated()
            ->assertJsonPath('data.summary.state', 'betaald')->assertJsonPath('data.booking.status', 'betaald');
        $this->assertSame(2, AuditEntry::query()->where('action', 'payment.registered')->count());
        $this->assertSame(0, AuditEntry::query()->where('metadata', 'like', '%Eerste termijn%')->count());
    }

    public function test_a_new_booking_stays_new_and_a_refund_shows_a_warning(): void
    {
        $new = $this->bookingWithLines(null, BookingStatus::New);
        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $as->postJson(self::URL.'/'.$new->id.'/betalingen', $this->payment($new, ['amount_cents' => 131500]))->assertCreated()
            ->assertJsonPath('data.booking.status', 'nieuw');

        $paid = $this->bookingWithLines(null, BookingStatus::Paid);
        $as->postJson(self::URL.'/'.$paid->id.'/betalingen', $this->payment($paid, ['amount_cents' => 131500]))->assertCreated();
        $as->postJson(self::URL.'/'.$paid->id.'/betalingen', $this->payment($paid, ['amount_cents' => -50000, 'method' => 'correctie']))->assertCreated()
            ->assertJsonPath('data.booking.status', 'betaald')
            ->assertJsonPath('data.status_warning', 'De aanmelding staat op betaald, maar er staat nog een bedrag open.');
    }

    public function test_a_second_submit_with_the_old_version_gets_409(): void
    {
        $booking = $this->bookingWithLines();
        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $body = $this->payment($booking);
        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $body)->assertCreated();
        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $body)->assertStatus(409);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_payment_input_is_checked(): void
    {
        $booking = $this->bookingWithLines();
        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking, ['amount_cents' => 0]))->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking, ['amount_cents' => 1.5]))->assertUnprocessable();
        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking, ['method' => 'cheque']))->assertUnprocessable()->assertJsonValidationErrors('method');
        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking, ['received_on' => now()->addDay()->format('Y-m-d')]))->assertUnprocessable()->assertJsonValidationErrors('received_on');
        $as->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking, ['note' => str_repeat('a', 501)]))->assertUnprocessable();
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_an_anonymised_booking_takes_no_payment(): void
    {
        $booking = $this->bookingWithLines();
        $booking->forceFill(['anonymized_at' => now()])->save();
        $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN)->postJson(self::URL.'/'.$booking->id.'/betalingen', $this->payment($booking))->assertStatus(409);
    }

    public function test_amounts_are_added_and_taken_away(): void
    {
        $booking = $this->bookingWithLines();
        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);

        $response = $as->postJson(self::URL.'/'.$booking->id.'/bedragen', ['kind' => 'korting', 'amount_cents' => 5000, 'description' => 'Vroegboekkorting', 'version' => $this->version($booking)])
            ->assertCreated()->assertJsonPath('data.summary.total_cents', 126500);
        $discountId = '';
        foreach ((array) $response->json('data.charges') as $line) {
            if (is_array($line) && $line['kind'] === 'korting' && is_string($line['id'])) {
                $discountId = $line['id'];
                $this->assertSame(-5000, $line['amount_cents']);
            }
        }
        $this->assertNotSame('', $discountId);

        $as->postJson(self::URL.'/'.$booking->id.'/bedragen', ['kind' => 'korting', 'amount_cents' => -100, 'version' => $this->version($booking)])->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        $as->postJson(self::URL.'/'.$booking->id.'/bedragen', ['kind' => 'overig', 'amount_cents' => 1000, 'version' => $this->version($booking)])->assertUnprocessable()->assertJsonValidationErrors('description');
        $as->postJson(self::URL.'/'.$booking->id.'/bedragen', ['kind' => 'reissom', 'amount_cents' => 1000, 'version' => $this->version($booking)])->assertUnprocessable()->assertJsonValidationErrors('kind');
        $as->postJson(self::URL.'/'.$booking->id.'/bedragen', ['kind' => 'overig', 'amount_cents' => -2000, 'description' => 'Tegoed', 'version' => $this->version($booking)])->assertCreated();

        $removed = $as->deleteJson(self::URL.'/'.$booking->id.'/bedragen/'.$discountId, ['version' => $this->version($booking)])->assertOk()
            ->assertJsonPath('data.summary.total_cents', 131500 - 2000)->assertJsonCount(1, 'data.removed_charges');
        $this->assertSame($discountId, $removed->json('data.removed_charges.0.id'));
        $as->deleteJson(self::URL.'/'.$booking->id.'/bedragen/'.$discountId, ['version' => $this->version($booking)])->assertNotFound();
        $as->deleteJson(self::URL.'/'.$booking->id.'/bedragen/'.$discountId, ['version' => 'oud'])->assertNotFound();

        $other = $this->bookingWithLines();
        $foreign = $other->charges()->first();
        $this->assertNotNull($foreign);
        $as->deleteJson(self::URL.'/'.$booking->id.'/bedragen/'.$foreign->id, ['version' => $this->version($booking)])->assertNotFound();
        $counts = AuditEntry::query()->whereIn('action', ['payment.charge_added', 'payment.charge_removed'])
            ->toBase()->selectRaw('action, count(*) AS total')->groupBy('action')->pluck('total', 'action')->map(fn (mixed $total): int => is_numeric($total) ? (int) $total : 0)->all();
        ksort($counts);
        $this->assertSame(['payment.charge_added' => 2, 'payment.charge_removed' => 1], $counts);
    }

    public function test_the_overview_has_views_a_trip_filter_and_a_total(): void
    {
        $norway = $this->trip('Noorwegen', '2027-07-01');
        $scotland = $this->trip('Schotland', '2027-08-01');
        $open = $this->bookingWithLines($norway);
        $paid = $this->bookingWithLines($norway, BookingStatus::Paid);
        $this->bookingWithLines($scotland);
        $overpaid = $this->bookingWithLines($scotland);
        $cancelled = $this->bookingWithLines($scotland, BookingStatus::Cancelled);
        $late = $this->bookingWithLines($scotland);
        $late->forceFill(['created_at' => now()->subDays(30)])->save();
        Payment::query()->create(['booking_id' => $paid->id, 'amount_cents' => 131500, 'method' => 'bank', 'received_on' => now()->format('Y-m-d')]);
        Payment::query()->create(['booking_id' => $overpaid->id, 'amount_cents' => 140000, 'method' => 'bank', 'received_on' => now()->format('Y-m-d')]);

        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $response = $as->getJson(self::URL)->assertOk()->assertJsonPath('total', 3)->assertJsonPath('truncated', false);
        ApiContract::assertMatches($response, 'payments.index');
        // Open: the two unpaid ones and the late one; sorted by departure, the cancelled one is left out.
        $this->assertSame(3 * 131500, $response->json('outstanding_cents'));
        $this->assertSame('Noorwegen', $response->json('items.0.trip.title'));
        $items = $response->json('items');
        $this->assertIsArray($items);
        $this->assertNotContains($cancelled->id, array_column($items, 'id'));

        $as->getJson(self::URL.'?weergave=te-laat')->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $late->id)->assertJsonPath('items.0.summary.overdue', 'aanbetaling');
        $as->getJson(self::URL.'?weergave=teveel')->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $overpaid->id)->assertJsonPath('items.0.summary.state', 'teveel');
        $as->getJson(self::URL.'?weergave=alles')->assertJsonPath('total', 6);
        $as->getJson(self::URL.'?weergave=onzin')->assertJsonPath('total', 3);
        $as->getJson(self::URL.'?reis='.$norway->id)->assertJsonPath('total', 1)->assertJsonPath('items.0.id', $open->id);
        $as->getJson(self::URL.'?reis=geen-uuid')->assertJsonPath('total', 3);
        $this->assertStringNotContainsString('email', (string) $response->getContent());
    }

    public function test_a_booking_that_was_paid_before_it_was_confirmed_moves_on_at_once(): void
    {
        $booking = $this->bookingWithLines(null, BookingStatus::New);
        Payment::query()->create(['booking_id' => $booking->id, 'amount_cents' => 131500, 'method' => 'bank', 'received_on' => now()->format('Y-m-d')]);

        $this->actingAs(User::factory()->role(Role::Office)->create())->withHeaders(self::SPA_ORIGIN)
            ->postJson('/api/aanmeldingen/'.$booking->id.'/status', ['from' => 'nieuw', 'to' => 'bevestigd'])->assertOk()
            ->assertJsonPath('data.status', 'betaald')->assertJsonCount(2, 'data.events');
        $this->assertNotNull($booking->refresh()->confirmed_at);

        $unpaid = $this->bookingWithLines(null, BookingStatus::New);
        $this->postJson('/api/aanmeldingen/'.$unpaid->id.'/status', ['from' => 'nieuw', 'to' => 'bevestigd'])->assertOk()
            ->assertJsonPath('data.status', 'bevestigd')->assertJsonPath('data.deposit_required_cents', 27000);
    }

    public function test_cancelled_and_anonymised_bookings_in_the_views(): void
    {
        $pay = fn (Booking $booking, int $cents): Payment => Payment::query()->create(['booking_id' => $booking->id, 'amount_cents' => $cents, 'method' => 'bank', 'received_on' => now()->format('Y-m-d')]);
        $this->bookingWithLines(null, BookingStatus::Cancelled);
        $toSettle = $this->bookingWithLines(null, BookingStatus::Cancelled);
        $pay($toSettle, 27000);
        $paidInFull = $this->bookingWithLines(null, BookingStatus::Cancelled);
        $pay($paidInFull, 131500);
        // Settled: the trip price is gone and the fees that stay equal what was paid.
        $settled = $this->bookingWithLines(null, BookingStatus::Cancelled);
        $settled->charges()->where('kind', 'reissom')->update(['removed_at' => now()]);
        $pay($settled, 2000);
        // The price was unknown and office added it as 'overig': paid in full, so still money to give back.
        $addedLater = $this->bookingWithLines(null, BookingStatus::Cancelled);
        $addedLater->charges()->where('kind', 'reissom')->update(['kind' => 'overig']);
        $pay($addedLater, 131500);
        $erased = $this->bookingWithLines(null, BookingStatus::Paid);
        $pay($erased, 131500);
        $erased->forceFill(['anonymized_at' => now()])->save();
        // Nobody can change these any more, so they are no work to do and no money to come in.
        foreach ([[BookingStatus::Cancelled, 27000], [BookingStatus::Confirmed, 200000], [BookingStatus::Confirmed, 100]] as [$status, $cents]) {
            $closed = $this->bookingWithLines(null, $status);
            $pay($closed, $cents);
            $closed->forceFill(['anonymized_at' => now()])->save();
        }

        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $ids = $as->getJson(self::URL.'?weergave=geannuleerd')->assertJsonPath('total', 3)->assertJsonPath('outstanding_cents', 0)->json('items.*.id');
        $this->assertEqualsCanonicalizing([$toSettle->id, $paidInFull->id, $addedLater->id], $ids);
        $all = $as->getJson(self::URL.'?weergave=alles')->assertJsonPath('total', 9)->assertJsonPath('outstanding_cents', 0);
        $this->assertContains('(verwijderd)', (array) $all->json('items.*.person_name'));
        $as->getJson(self::URL)->assertJsonPath('total', 0);
        $as->getJson(self::URL.'?weergave=teveel')->assertJsonPath('total', 0);

        $todo = collect((array) $as->getJson('/api/overzicht')->assertOk()->json('todo'))->pluck('count', 'key');
        $this->assertSame(3, $todo['cancelled-payments']);
        $this->assertSame(0, $todo['late-payments']);
    }

    public function test_a_discount_without_a_price_asks_nothing(): void
    {
        $booking = $this->bookingWithLines();
        $booking->charges()->where('kind', 'reissom')->update(['kind' => 'korting', 'amount_cents' => -1000]);
        $booking->forceFill(['created_at' => now()->subDays(60)])->save();

        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL.'/'.$booking->id)->assertOk()->assertJsonPath('data.summary.priced', false)
            ->assertJsonPath('data.summary.deposit_required_cents', 0)->assertJsonPath('data.summary.overdue', '');
        $as->getJson(self::URL.'?weergave=te-laat')->assertOk()->assertJsonPath('total', 0);
        $this->assertFalse(app(PaymentPositions::class)->for([$booking->id])[$booking->id]->priced);
        $this->actingAs(User::factory()->role(Role::Office)->create())->getJson('/api/aanmeldingen/'.$booking->id)->assertOk()
            ->assertJsonPath('data.deposit_required_cents', null);
    }

    public function test_the_departures_to_filter_on(): void
    {
        $this->trip('Zonder aanmelding');
        $past = $this->bookingWithLines($this->trip('Voorbij', '2020-01-01'));
        $this->bookingWithLines($this->trip('Later', now()->addDays(60)->format('Y-m-d')));
        $this->bookingWithLines($this->trip('Eerst', now()->addDays(30)->format('Y-m-d')));

        $this->getJson(self::URL.'/vertrekken')->assertUnauthorized();
        $this->actingAs(User::factory()->role(Role::Editor)->create())->withHeaders(self::SPA_ORIGIN)->getJson(self::URL.'/vertrekken')->assertForbidden();
        $this->actingAs($this->accountant())->getJson(self::URL.'/vertrekken')->assertOk()->assertJsonPath('items.*.title', ['Eerst', 'Later', 'Voorbij'])
            ->assertJsonPath('items.2.id', $past->trip_id);
    }

    public function test_the_overview_pages(): void
    {
        $trip = $this->trip();
        for ($each = 0; $each < 52; $each++) {
            $this->bookingWithLines($trip);
        }
        $as = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN);
        $as->getJson(self::URL)->assertJsonPath('total', 52)->assertJsonPath('pages', 2)->assertJsonCount(50, 'items');
        $as->getJson(self::URL.'?pagina=2')->assertJsonCount(2, 'items');
        $as->getJson(self::URL.'?pagina=99')->assertJsonPath('page', 2);
    }

    public function test_the_export_is_an_excel_file_and_is_audited(): void
    {
        $this->bookingWithLines();
        $response = $this->actingAs($this->accountant())->withHeaders(self::SPA_ORIGIN)->get(self::URL.'/overzicht.xlsx?weergave=alles');
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->assertHeader('content-disposition');
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
        $entry = AuditEntry::query()->where('action', 'payment.exported')->sole();
        $this->assertSame('alles', $entry->metadata['view'] ?? null);
    }

    public function test_the_terms_are_settings(): void
    {
        $this->actingAs(User::factory()->role(Role::Administrator)->create())->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen')->assertOk()
            ->assertJsonFragment(['id' => 'betalingen']);
    }
}
