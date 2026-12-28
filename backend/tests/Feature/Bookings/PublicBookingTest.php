<?php

namespace Tests\Feature\Bookings;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingConfirmationNotification;
use App\Domains\Bookings\BookingMails;
use App\Domains\Bookings\BookingPresenter;
use App\Domains\Bookings\BookingReceivedNotification;
use App\Domains\Bookings\BookingSource;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Bookings\GuardianConfirmationNotification;
use App\Domains\Bookings\PublicBookingController;
use App\Domains\Captcha\CaptchaSettings;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Mail\MailText;
use App\Domains\Payments\OnlinePayments;
use App\Domains\Persons\Consent;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\Trip;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Mail\ConfiguresMail;

/**
 * POST /api/public/aanmelden: the public booking form on the API. Limits, honeypot, field rules, trip checks, captcha
 * as the last check, the booking itself and the mails through the queue.
 */
class PublicBookingTest extends BookingsTestCase
{
    use ConfiguresMail;

    private const URL = '/api/public/aanmelden';

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('visitor|127.0.0.1');
        Notification::fake();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function published(string $title, int $days, array $values = []): Trip
    {
        return $this->trip($title, now('Europe/Amsterdam')->addDays($days)->format('Y-m-d'),
            $values + ['published' => true, 'guide_id' => $this->guide()->id]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function openTrip(array $values = []): Trip
    {
        return $this->published('Noorwegen', 60, $values + ['price_cents' => 129_500, 'deposit_cents' => 25_000, 'trip_code' => 'NO27']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function form(Trip $trip, array $overrides = []): array
    {
        $body = $this->body($trip, $overrides + ['email_confirm' => 'ANNE@example.com']);
        unset($body['source'], $body['note']);

        return $body;
    }

    private function linesOf(MailMessage $mail): string
    {
        return implode("\n", array_map(fn (mixed $line): string => $line instanceof Htmlable ? $line->toHtml() : (is_string($line) ? $line : ''), $mail->introLines));
    }

    public function test_a_name_with_a_web_address_is_refused(): void
    {
        $trip = $this->openTrip();
        foreach (['Win nu op www.voorbeeld.nl/prijs', 'https://x.example', 'voorbeeld.nl', 'Klik x-y.com nu', 'bit.ly/abc', 'Win: t.me/spam', 'casino.pro'] as $name) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.random_int(1, 250)])->postJson(self::URL, $this->form($trip, ['call_name' => $name]))
                ->assertUnprocessable()->assertJsonValidationErrors(['call_name' => 'alleen een naam']);
        }
        $this->assertSame(0, Booking::query()->count());
        $this->postJson(self::URL, $this->form($trip, ['first_names' => 'J.P.Chr. de', 'call_name' => 'Jan-Piet', 'last_name' => "van 't Hof-St.Clair"]))->assertStatus(202);
    }

    public function test_a_visitor_books_a_trip(): void
    {
        $trip = $this->openTrip();
        $this->postJson(self::URL, $this->form($trip, [
            'church' => 'Hervormd', 'consent_religion' => true, 'particulars' => 'Notenallergie', 'consent_health' => true,
        ]))->assertStatus(202)->assertExactJson(['message' => 'Ontvangen.']);

        $booking = Booking::query()->sole();
        $this->assertSame(BookingSource::Form, $booking->source);
        $this->assertSame('Aangemeld via de website', $booking->events()->sole()->note);
        $this->assertNull($booking->events()->sole()->actor_id);
        $person = Person::query()->findOrFail($booking->person_id);
        $this->assertSame(['church' => 'Hervormd'], $person->block(PersonBlock::Religion));
        $this->assertEqualsCanonicalizing(['voorwaarden', 'art9_religie', 'art9_gezondheid'], Consent::query()->toBase()->pluck('kind')->all());
        $this->assertSame(3, $booking->charges()->count());
        // No mail server configured: no mails.
        Notification::assertNothingSent();
    }

    public function test_the_fields_are_checked_like_the_old_form(): void
    {
        $trip = $this->openTrip();
        $this->postJson(self::URL, $this->form($trip, ['email_confirm' => 'ander@example.com', 'postal_code' => '!!', 'consent' => false]))
            ->assertStatus(422)->assertJsonValidationErrors(['postal_code', 'consent']);
        $this->postJson(self::URL, $this->form($trip, ['email_confirm' => 'ander@example.com']))
            ->assertStatus(422)->assertJsonValidationErrors(['email_confirm']);
        $this->postJson(self::URL, $this->form($trip, ['church' => 'Hervormd']))
            ->assertStatus(422)->assertJsonValidationErrors(['consent_religion']);
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_the_trip_must_be_published_upcoming_and_not_full(): void
    {
        $this->postJson(self::URL, $this->form($this->openTrip(['published' => false])))->assertNotFound();
        $this->postJson(self::URL, $this->form($this->trip(), ['trip_id' => fake()->uuid()]))->assertNotFound();
        $past = $this->published('Voorbij', -1);
        $this->postJson(self::URL, $this->form($past))->assertStatus(409)->assertJsonPath('message', 'Deze reis is al vertrokken.');
        $full = $this->published('Vol', 9, ['fully_booked' => true]);
        $this->postJson(self::URL, $this->form($full))->assertStatus(409)->assertJsonPath('message', 'Deze reis is volgeboekt.');
        $last = $this->published('Laatste plek', 9, ['capacity' => 1]);
        $this->booking($last);
        $this->postJson(self::URL, $this->form($last))->assertStatus(409);
        $this->assertSame(1, Booking::query()->count());
    }

    public function test_a_filled_honeypot_gets_the_same_answer_and_stores_nothing(): void
    {
        $this->postJson(self::URL, $this->form($this->openTrip(), ['website' => 'https://spam.example']))
            ->assertStatus(202)->assertExactJson(['message' => 'Ontvangen.']);
        $this->postJson(self::URL, ['website' => 'x'])->assertStatus(202);
        $this->assertSame(0, Booking::query()->count());
        $this->assertSame(0, Person::query()->count());
    }

    public function test_ten_bookings_per_visitor_per_ten_minutes(): void
    {
        $trip = $this->openTrip();
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson(self::URL, ['trip_id' => $trip->id])->assertStatus(422);
        }
        $this->postJson(self::URL, $this->form($trip))->assertStatus(429)
            ->assertJsonPath('message', 'Te veel aanmeldingen in korte tijd. Probeer het over tien minuten opnieuw.');
    }

    public function test_the_visitor_address_comes_from_the_site_only_with_the_shared_token(): void
    {
        config(['services.public_site.token' => 'gedeeld-test-token']);
        $trip = $this->openTrip();
        $site = ['X-Avanta-Site-Token' => 'gedeeld-test-token', 'X-Avanta-Visitor-Ip' => '203.0.113.7'];
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->withHeaders($site)->postJson(self::URL, ['trip_id' => $trip->id])->assertStatus(422);
        }
        $this->withHeaders($site)->postJson(self::URL, ['trip_id' => $trip->id])->assertStatus(429);
        // Another visitor through the site, and a wrong token (falls back to the own address), still pass.
        $this->withHeaders(['X-Avanta-Visitor-Ip' => '203.0.113.8'] + $site)->postJson(self::URL, ['trip_id' => $trip->id])->assertStatus(422);
        $this->withHeaders(['X-Avanta-Site-Token' => 'fout'] + $site)->postJson(self::URL, ['trip_id' => $trip->id])->assertStatus(422);
        RateLimiter::clear('visitor|203.0.113.7');
        RateLimiter::clear('visitor|203.0.113.8');
    }

    public function test_the_captcha_is_the_last_check(): void
    {
        $registry = app(SettingsRegistry::class);
        $group = $registry->group('toegang');
        $this->assertNotNull($group);
        $section = $group->section('captcha');
        $this->assertNotNull($section);
        app(SettingsService::class)->update($group, $section, [
            CaptchaSettings::ENABLED => true,
            CaptchaSettings::SITE_KEY => '6LabcdefghijklmnopqrstuvwxyzABCDEFGHIJ12',
            CaptchaSettings::SECRET => 'geheime-sleutel-van-google',
            CaptchaSettings::ON_UNREACHABLE => 'block',
        ], null);
        Http::fake(['*' => Http::sequence()
            ->push(['success' => true, 'score' => 0.1, 'action' => 'aanmelden'])
            ->push(['success' => true, 'score' => 0.9, 'action' => 'aanmelden'])->pushStatus(500)]);
        $trip = $this->openTrip();

        $this->postJson(self::URL, $this->form($trip, ['postal_code' => '!!']))->assertStatus(422);
        Http::assertNothingSent();
        $this->postJson(self::URL, $this->form($trip, ['captcha_token' => 'token']))->assertStatus(422)->assertJsonStructure(['message']);
        $this->assertSame(0, Booking::query()->count());

        $this->postJson(self::URL, $this->form($trip, ['captcha_token' => 'token']))->assertStatus(202);
        $this->assertSame(1, Booking::query()->count());

        // Google does not answer: the code tells the site to show this message instead of a general one.
        $this->postJson(self::URL, $this->form($trip, ['captcha_token' => 'token']))->assertStatus(503)->assertJsonPath('code', 'captcha_unavailable');
    }

    public function test_the_mails_go_through_the_queue_with_only_ordinary_data(): void
    {
        $this->configureMailServer();
        $this->saveMailSettings('meldingen', ['notify_email' => 'kantoor@example.com']);
        $trip = $this->openTrip(['extra_costs_cents' => 5_000]);
        $birth = now('Europe/Amsterdam')->subYears(12)->format('Y-m-d');
        $this->postJson(self::URL, $this->form($trip, [
            'birth_date' => $birth, 'particulars' => 'Notenallergie', 'consent_health' => true, 'last_name' => 'de Vries [klik](/x)',
            'guardian_name' => 'Moeder de Vries', 'guardian_relation' => 'ouder', 'guardian_email' => 'Moeder@example.com', 'consent_guardian' => true,
        ]))->assertStatus(202);
        $reference = Booking::query()->sole()->reference;

        Notification::assertSentTo(new AnonymousNotifiable, BookingReceivedNotification::class, function (BookingReceivedNotification $mail, array $channels, AnonymousNotifiable $to) use ($reference): bool {
            $text = $this->linesOf($mail->toMail($to));

            return $to->routes['mail'] === 'kantoor@example.com' && $mail->reference === $reference
                && ! str_contains($text, 'Notenallergie') && str_contains($text, 'Mobiel: 0612345678');
        });
        Notification::assertSentTo(new AnonymousNotifiable, BookingConfirmationNotification::class, function (BookingConfirmationNotification $mail, array $channels, AnonymousNotifiable $to): bool {
            $text = $this->linesOf($mail->toMail($to));

            return $to->routes['mail'] === 'anne@example.com' && str_contains($text, 'Totaal: € 1.315,00')
                && str_contains($text, 'Nu te betalen (aanbetaling): € 270,00 (€ 250,00 aanbetaling + € 15,00 boekingskosten + € 5,00 SGR-garantie)') && str_contains($text, 'Bijkomende kosten (ter plaatse): € 50,00')
                && ! str_contains($text, 'Notenallergie');
        });
        Notification::assertSentTo(new AnonymousNotifiable, GuardianConfirmationNotification::class, function (GuardianConfirmationNotification $mail, array $channels, AnonymousNotifiable $to): bool {
            $text = $this->linesOf($mail->toMail($to));

            return $to->routes['mail'] === 'moeder@example.com' && str_contains($text, 'Anne de Vries \[klik\](/x)');
        });
        Notification::assertCount(3);
    }

    public function test_settings_switch_mails_off_and_confirmations_are_limited_per_address(): void
    {
        $this->configureMailServer();
        $this->saveMailSettings('meldingen', ['notify_email' => 'kantoor@example.com', 'notify_booking' => false]);
        $birth = now('Europe/Amsterdam')->subYears(12)->format('Y-m-d');
        $guardian = ['birth_date' => $birth, 'guardian_name' => 'Moeder', 'guardian_relation' => 'ouder', 'guardian_email' => 'moeder@example.com', 'consent_guardian' => true];
        $trip = $this->openTrip();
        // Four different children with the same addresses: the fourth booking stands, its mails are skipped.
        foreach (['Anne', 'Bert', 'Carla', 'Daan'] as $firstName) {
            $this->postJson(self::URL, $this->form($trip, $guardian + ['first_names' => $firstName]))->assertStatus(202);
        }
        $this->assertSame(4, Booking::query()->count());
        Notification::assertNotSentTo(new AnonymousNotifiable, BookingReceivedNotification::class);
        Notification::assertSentTimes(GuardianConfirmationNotification::class, BookingMails::CONFIRMATIONS_PER_ADDRESS_PER_DAY);
        Notification::assertSentTimes(BookingConfirmationNotification::class, BookingMails::CONFIRMATIONS_PER_ADDRESS_PER_DAY);

        $this->saveMailSettings('bevestiging', ['booking_confirm_enabled' => false]);
        $this->postJson(self::URL, $this->form($trip, ['email' => 'eva@example.com', 'email_confirm' => 'eva@example.com']))->assertStatus(202);
        Notification::assertSentTimes(BookingConfirmationNotification::class, BookingMails::CONFIRMATIONS_PER_ADDRESS_PER_DAY);
    }

    public function test_a_repeated_booking_of_the_same_person_is_received_once(): void
    {
        $this->configureMailServer();
        $trip = $this->openTrip();
        $this->postJson(self::URL, $this->form($trip))->assertStatus(202);
        $this->postJson(self::URL, $this->form($trip))->assertStatus(202)->assertExactJson(['message' => 'Ontvangen.']);

        $this->assertSame(1, Booking::query()->count());
        Notification::assertSentTimes(BookingConfirmationNotification::class, 1);
        $this->assertSame(1, RateLimiter::attempts(PublicBookingController::CEILING_KEY));
        $notes = Booking::query()->sole()->events()->pluck('note')->all();
        $this->assertContains('Opnieuw aangemeld via de website; niet opnieuw opgeslagen. Neem contact op als de gegevens kunnen afwijken.', $notes);
    }

    public function test_a_double_click_for_the_last_seat_is_not_told_the_trip_is_full(): void
    {
        $trip = $this->published('Laatste plek', 9, ['capacity' => 1]);
        $this->postJson(self::URL, $this->form($trip))->assertStatus(202);
        $this->postJson(self::URL, $this->form($trip))->assertStatus(202);
        $this->postJson(self::URL, $this->form($trip, ['first_names' => 'Bert']))->assertStatus(409);
        $this->assertSame(1, Booking::query()->count());

        // Later the answer is the same for everyone, so it does not tell who is booked.
        $this->travel(2)->hours();
        $this->postJson(self::URL, $this->form($trip))->assertStatus(409);
    }

    public function test_the_amount_to_pay_now_is_what_the_crm_expects(): void
    {
        $now = function (?int $price, ?int $deposit): string {
            foreach (BookingMails::amountRows(['price_cents' => $price, 'deposit_cents' => $deposit, 'extra_costs_cents' => null], 'aanbetaling') as [$label, $value]) {
                if (str_starts_with($label, 'Nu te betalen')) {
                    return $value;
                }
            }

            return '';
        };
        $this->assertSame('het bedrag ontvang je van kantoor', $now(129500, null));
        $this->assertSame('het bedrag ontvang je van kantoor', $now(129500, 0));
        $this->assertSame('€ 120,00', $now(10000, 25000));
        $this->assertSame('het bedrag ontvang je van kantoor', $now(null, 25000));
    }

    public function test_the_mail_and_the_booking_agree_on_the_first_payment(): void
    {
        $office = User::factory()->role(Role::Office)->create();
        foreach ([[129500, 25000], [10000, 25000], [null, 25000], [129500, null], [null, null]] as $index => [$price, $deposit]) {
            $trip = $this->published('Reis '.$index, 60, ['price_cents' => $price, 'deposit_cents' => $deposit]);
            $this->postJson(self::URL, $this->form($trip))->assertStatus(202);
            $booking = Booking::query()->where('trip_id', $trip->id)->sole();
            $rows = array_column(BookingMails::amountRows(['price_cents' => $price, 'deposit_cents' => $deposit, 'extra_costs_cents' => null], 'aanbetaling'), 1, 0);
            $required = app(BookingPresenter::class)->detail($booking, $office)['deposit_required_cents'];
            $state = app(OnlinePayments::class)->stateOf($booking);

            $this->assertTrue($required === null || is_int($required));
            $this->assertStringContainsString($required === null ? 'het bedrag ontvang je van kantoor' : MailText::euro($required), $rows['Nu te betalen (aanbetaling)']);
            $this->assertSame($required ?? 0, $state['summary']->depositRequiredCents);
            if ($price === null) {
                // Only the fees are known: nothing to pay online, and paying more never makes the booking "betaald".
                $this->assertSame(0, $state['amount_cents']);
                $this->assertNull($state['summary']->nextBookingStatus(BookingStatus::Confirmed));
            }
        }
    }

    public function test_the_overall_ceiling_counts_only_valid_bookings(): void
    {
        $trip = $this->openTrip();
        for ($attempt = 0; $attempt < 4; $attempt++) {
            $this->postJson(self::URL, ['trip_id' => $trip->id])->assertUnprocessable();
        }
        $this->assertSame(0, RateLimiter::attempts(PublicBookingController::CEILING_KEY));

        for ($attempt = 0; $attempt < PublicBookingController::CEILING_PER_HOUR; $attempt++) {
            RateLimiter::hit(PublicBookingController::CEILING_KEY, 3600);
        }
        $this->postJson(self::URL, $this->form($trip))->assertTooManyRequests()
            ->assertJsonPath('message', 'Het aanmelden is even erg druk. Probeer het over een uur opnieuw.');
        $this->assertSame(0, Booking::query()->count());
    }

    public function test_the_site_shows_a_trip_without_seats_as_full(): void
    {
        $trip = $this->openTrip(['capacity' => 1]);
        $url = '/api/public/reizen/'.$trip->slug;
        $this->getJson($url)->assertOk()->assertJsonPath('fully_booked', false);
        $this->postJson(self::URL, $this->form($trip))->assertStatus(202);

        Cache::flush();
        $this->getJson($url)->assertOk()->assertJsonPath('fully_booked', true);
        $this->getJson('/api/public/reizen')->assertOk()->assertJsonPath('items.0.fully_booked', true);
        $this->getJson('/api/public/reizen?beschikbaar=1')->assertOk()->assertJsonPath('items', []);

        Booking::query()->update(['status' => BookingStatus::Cancelled->value]);
        Cache::flush();
        $this->getJson($url)->assertOk()->assertJsonPath('fully_booked', false);
        $this->getJson('/api/public/reizen?beschikbaar=1')->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_after_an_offer_the_old_price_is_shown_and_charged_again(): void
    {
        $today = now('Europe/Amsterdam')->format('Y-m-d');
        $trip = $this->openTrip(['price_cents' => 100_000, 'old_price_cents' => 120_000, 'offer_until' => $today]);
        $url = '/api/public/reizen/'.$trip->slug;
        $this->getJson($url)->assertOk()->assertJsonPath('price_cents', 100_000)->assertJsonPath('old_price_cents', 120_000)->assertJsonPath('offer_until', $today);

        $trip->forceFill(['offer_until' => now('Europe/Amsterdam')->subDay()->format('Y-m-d')])->save();
        Cache::flush();
        $this->getJson($url)->assertOk()->assertJsonPath('price_cents', 120_000)->assertJsonPath('old_price_cents', null)->assertJsonPath('offer_until', null);
        $this->postJson(self::URL, $this->form($trip))->assertStatus(202);
        $this->assertSame(120_000, Booking::query()->sole()->price_cents);

        // Without an old price only the text of the offer goes.
        $trip->forceFill(['old_price_cents' => null])->save();
        Cache::flush();
        $this->getJson($url)->assertOk()->assertJsonPath('price_cents', 100_000)->assertJsonPath('offer_until', null);
    }
}
