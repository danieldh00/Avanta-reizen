<?php

namespace Tests\Feature\Retention;

use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Payments\OnlinePayment;
use App\Domains\Payments\OnlinePaymentStatus;
use App\Domains\Payments\Payment;
use App\Domains\Payments\PaymentMethod;
use App\Domains\Persons\ConsentKind;
use App\Domains\Persons\Person;
use App\Domains\Persons\PersonBlock;
use App\Domains\Persons\PersonErasure;
use App\Domains\Persons\PersonRegistry;
use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionPartlyFailed;
use App\Domains\Retention\RetentionRule;
use App\Domains\Retention\RetentionRules;
use App\Domains\Retention\RetentionRun;
use App\Domains\Retention\RetentionRunner;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use App\Domains\Traveller\CustomerAccount;
use App\Domains\Trips\Trip;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Tests\Feature\Bookings\BookingsTestCase;

/**
 * The retention rules that wipe personal data for good (H13): persons, bookings and traveller accounts. Every rule is
 * tested on both sides of its boundary, and on what must never go: data of a coming trip and anything with a payment.
 */
class PersonalDataRetentionTest extends BookingsTestCase
{
    private const BLOCKS = [
        'identity_data' => ['birth_date' => '2001-02-03', 'nationality' => 'Nederlandse', 'document_number' => 'NX1234567'],
        'special_data' => ['church' => 'PKN'],
        'health_data' => ['particulars' => 'Notenallergie'],
        'emergency_data' => ['emergency_phone' => '0612345678'],
        'guardian_data' => ['guardian_name' => 'Kees'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-28 03:15', 'Europe/Amsterdam'));
    }

    /**
     * A person whose record (and last activity) dates from the given day.
     *
     * @param  array<string, string>  $plain
     * @param  array<string, array<string, string>>  $blocks
     */
    private function personSince(string $day, array $plain = [], array $blocks = self::BLOCKS): Person
    {
        $person = $this->person($plain + ['email' => fake()->unique()->userName().'@example.com'], $blocks);
        Person::query()->whereKey($person->id)->toBase()->update(['last_activity_at' => CarbonImmutable::parse($day.' 12:00', 'Europe/Amsterdam')]);

        return $person->refresh();
    }

    private function tripOn(string $departure, ?int $days = null): Trip
    {
        return $this->trip('Reis '.fake()->unique()->numberBetween(1, 1_000_000), $departure, $days === null ? [] : ['duration_days' => $days]);
    }

    private function cancelled(string $moment, ?Person $person = null, string $departure = '2026-08-01'): Booking
    {
        $booking = $this->booking($this->tripOn($departure), $person, BookingStatus::Cancelled);
        $booking->cancelled_at = CarbonImmutable::parse($moment, 'Europe/Amsterdam')->utc();
        $booking->save();

        return $booking;
    }

    private function anonymised(string $departure, int $days = 1): Booking
    {
        $booking = $this->booking($this->tripOn($departure, $days), status: BookingStatus::Paid);
        $booking->anonymized_at = CarbonImmutable::now();
        $booking->save();

        return $booking;
    }

    private function account(string $email, string $lastLogin): CustomerAccount
    {
        $account = new CustomerAccount(['email' => $email, 'password' => 'een-lang-wachtwoord']);
        $account->forceFill(['verified_at' => CarbonImmutable::parse('2020-01-01'), 'last_login_at' => CarbonImmutable::parse($lastLogin.' 12:00', 'Europe/Amsterdam')])->save();

        return $account;
    }

    private function rule(string $key): RetentionRule
    {
        foreach ($this->app->make(RetentionRules::class)->all() as $rule) {
            if ($rule->key() === $key) {
                return $rule;
            }
        }
        $this->fail("No rule {$key}.");
    }

    /** Runs one rule and checks that the preview promised the same number. */
    private function purge(string $key): int
    {
        $rule = $this->rule($key);
        $now = CarbonImmutable::now();
        $promised = $rule->count($now);
        $done = $rule->purge($now);
        $this->assertSame($promised, $done, 'The preview matches the round.');
        $this->assertSame(0, $rule->count($now), 'A second round has nothing left.');

        return $done;
    }

    private function setting(string $key, int|bool $value): void
    {
        $group = $this->app->make(SettingsRegistry::class)->group('bewaartermijnen');
        $section = $group?->section('avg');
        $this->assertNotNull($group);
        $this->assertNotNull($section);
        $this->app->make(SettingsService::class)->update($group, $section, [$key => $value], null);
    }

    public function test_special_data_goes_the_day_after_the_term_and_the_birth_date_stays(): void
    {
        // Term 1 month, today 28-12-2026: a trip that ended on 27-11 is past it, one that ended on 28-11 is not.
        $past = $this->personSince('2026-01-10');
        $this->booking($this->tripOn('2026-11-18', 10), $past);
        $edge = $this->personSince('2026-01-10');
        $this->booking($this->tripOn('2026-11-19', 10), $edge);

        $this->assertSame(1, $this->purge('persons_special'));

        $past->refresh();
        $this->assertSame(['birth_date' => '2001-02-03'], $past->block(PersonBlock::Identity));
        foreach ([PersonBlock::Religion, PersonBlock::Health, PersonBlock::Emergency, PersonBlock::Guardian] as $block) {
            $this->assertFalse($past->hasBlock($block), $block->value);
            $this->assertTrue($edge->refresh()->hasBlock($block), $block->value);
        }
        $this->assertSame('NX1234567', $edge->block(PersonBlock::Identity)['document_number']);
        // The person is still known, also by the match key.
        $this->assertSame('de Vries', $past->last_name);
        $this->assertNull($past->anonymized_at);
        $this->assertSame($past->id, $this->register($past->email)->id);
    }

    public function test_a_coming_trip_keeps_everything_however_old_the_person_is(): void
    {
        $person = $this->personSince('2015-01-01');
        $this->booking($this->tripOn('2015-07-01'), $person);
        $this->booking($this->tripOn('2027-07-01'), $person);
        // On the road today: departed before, returns later.
        $travelling = $this->personSince('2015-01-01');
        $this->booking($this->tripOn('2026-12-20', 14), $travelling);

        $this->assertSame(0, $this->purge('persons_special'));
        $this->assertSame(0, $this->purge('persons_inactive'));
        $this->assertTrue($person->refresh()->hasBlock(PersonBlock::Health));
        $this->assertTrue($travelling->refresh()->hasBlock(PersonBlock::Health));
    }

    public function test_a_cancelled_coming_trip_counts_from_the_cancellation(): void
    {
        $person = $this->personSince('2026-01-01');
        $this->cancelled('2026-03-01 10:00', $person, '2027-07-01');

        $this->assertSame(1, $this->purge('persons_special'));
        $this->assertFalse($person->refresh()->hasBlock(PersonBlock::Health));
    }

    public function test_recent_activity_without_a_trip_keeps_the_data(): void
    {
        $person = $this->personSince('2026-12-01');
        $this->booking($this->tripOn('2020-07-01'), $person);
        $this->assertSame(0, $this->purge('persons_special'));
        $this->assertSame(0, $this->purge('persons_inactive'));
        $this->assertTrue($person->refresh()->hasBlock(PersonBlock::Health));
    }

    public function test_new_special_data_after_a_wipe_is_wiped_again_in_its_turn(): void
    {
        $person = $this->personSince('2026-01-01');
        $this->assertSame(1, $this->purge('persons_special'));
        $this->assertNotNull($person->refresh()->blocks_purged_at);

        $person->setBlock(PersonBlock::Health, ['particulars' => 'Epilepsie']);
        $person->save();
        $this->assertNull($person->refresh()->blocks_purged_at);
        $this->assertSame(1, $this->purge('persons_special'));
        $this->assertFalse($person->refresh()->hasBlock(PersonBlock::Health));
    }

    public function test_an_unreadable_identity_block_stays_and_the_rest_goes(): void
    {
        $broken = $this->personSince('2026-01-01');
        $fine = $this->personSince('2026-01-01');
        Person::query()->whereKey($broken->id)->toBase()->update(['identity_data' => $fine->getRawOriginal('identity_data')]);
        $rule = $this->rule('persons_special');

        try {
            $rule->purge(CarbonImmutable::now());
            $this->fail('A failed record must be reported.');
        } catch (RetentionPartlyFailed $partly) {
            $this->assertSame([1, 1], [$partly->done, $partly->failed]);
        }

        $broken->refresh();
        $this->assertTrue($broken->hasBlock(PersonBlock::Identity));
        $this->assertFalse($broken->hasBlock(PersonBlock::Health));
        $this->assertSame(['birth_date' => '2001-02-03'], $fine->refresh()->block(PersonBlock::Identity));
        // The round keeps the count and is marked as failed; the person comes back every night until it is solved.
        $run = $this->app->make(RetentionRunner::class)->run(RetentionRun::TRIGGER_SCHEDULE);
        $this->assertTrue($run->failed);
        $this->assertSame(0, $run->counts['persons_special']);
    }

    public function test_a_person_is_anonymised_after_the_term_and_the_booking_stays_for_the_books(): void
    {
        // Term 24 months: the last day 27-12-2024 is past it, 28-12-2024 is not.
        $past = $this->personSince('2024-01-01', ['email' => 'oud@example.com']);
        $past->consents()->create(['kind' => ConsentKind::Terms->value, 'given_by' => 'deelnemer', 'text_version' => '2026-12']);
        $booking = $this->booking($this->tripOn('2024-12-20', 8), $past, BookingStatus::Paid);
        $booking->travel_with = 'Kees';
        $booking->save();
        Payment::query()->create(['booking_id' => $booking->id, 'amount_cents' => 50000, 'method' => PaymentMethod::cases()[0], 'received_on' => '2024-10-01', 'note' => '']);
        $edge = $this->personSince('2024-01-01');
        $this->booking($this->tripOn('2024-12-21', 8), $edge);

        $this->assertSame(1, $this->purge('persons_inactive'));

        $past->refresh();
        $this->assertNotNull($past->anonymized_at);
        $this->assertSame(PersonErasure::ANONYMISED_NAME, $past->last_name);
        $this->assertSame('', $past->email);
        $this->assertFalse($past->hasBlock(PersonBlock::Identity));
        $this->assertSame(1, $past->consents()->count());
        $booking->refresh();
        $this->assertNotNull($booking->anonymized_at);
        $this->assertSame('', $booking->travel_with);
        $this->assertSame(BookingStatus::Paid, $booking->status);
        $this->assertSame(1, Payment::query()->where('booking_id', $booking->id)->count());
        $this->assertNull($edge->refresh()->anonymized_at);
        // Still accounted for by a booking, so the empty row stays.
        $this->assertSame(0, $this->purge('persons_erased'));
    }

    public function test_an_erased_person_without_bookings_goes_with_the_consents(): void
    {
        $erased = $this->personSince('2026-12-01');
        $erased->consents()->create(['kind' => ConsentKind::Terms->value, 'given_by' => 'deelnemer', 'text_version' => '2026-12']);
        $this->app->make(PersonErasure::class)->erase($erased);
        $known = $this->personSince('2026-12-01');

        $this->assertSame(1, $this->purge('persons_erased'));
        $this->assertSame([$known->id], Person::query()->pluck('id')->all());
        $this->assertSame(0, DB::table('consents')->count());
    }

    public function test_a_cancelled_booking_without_payment_goes_after_the_term(): void
    {
        // Term 6 months. The day counts in the Netherlands: 28-06 00:30 there is still 27-06 in UTC and stays.
        $past = $this->cancelled('2026-06-27 23:30');
        $edge = $this->cancelled('2026-06-28 00:30');
        $active = $this->booking($this->tripOn('2020-01-01'));

        $this->assertSame(1, $this->purge('bookings_cancelled'));
        $this->assertNull(Booking::query()->find($past->id));
        $this->assertNotNull(Booking::query()->find($edge->id));
        $this->assertNotNull(Booking::query()->find($active->id));
        // The person follows its own term.
        $this->assertNotNull(Person::query()->find($past->person_id));
    }

    public function test_a_cancelled_booking_with_any_trace_of_a_payment_stays(): void
    {
        $paid = $this->cancelled('2020-01-01 10:00');
        Payment::query()->create(['booking_id' => $paid->id, 'amount_cents' => 100, 'method' => PaymentMethod::cases()[0], 'received_on' => '2019-12-01', 'note' => '']);
        // Paid and taken back: both lines belong to the books.
        $refunded = $this->cancelled('2020-01-01 10:00');
        foreach ([100, -100] as $amount) {
            Payment::query()->create(['booking_id' => $refunded->id, 'amount_cents' => $amount, 'method' => PaymentMethod::cases()[0], 'received_on' => '2019-12-01', 'note' => '']);
        }
        $online = $this->cancelled('2020-01-01 10:00');
        OnlinePayment::query()->create(['booking_id' => $online->id, 'kind' => 'aanbetaling', 'amount_cents' => 100, 'status' => OnlinePaymentStatus::Paid, 'checkout_url' => '']);
        $status = $this->cancelled('2020-01-01 10:00');
        $status->events()->create(['from_status' => BookingStatus::DepositPaid, 'to_status' => BookingStatus::Cancelled, 'note' => '']);
        // An attempt that failed is no payment.
        $attempt = $this->cancelled('2020-01-01 10:00');
        OnlinePayment::query()->create(['booking_id' => $attempt->id, 'kind' => 'aanbetaling', 'amount_cents' => 100, 'status' => OnlinePaymentStatus::Failed, 'checkout_url' => '']);

        $this->assertSame(1, $this->purge('bookings_cancelled'));
        $this->assertEqualsCanonicalizing([$paid->id, $refunded->id, $online->id, $status->id], Booking::query()->pluck('id')->all());
    }

    public function test_only_anonymised_bookings_go_after_the_fiscal_term(): void
    {
        // Term 7 whole calendar years after the year of the last event: 2018 is past it, 2019 is not.
        $past = $this->anonymised('2018-12-24', 8);
        Payment::query()->create(['booking_id' => $past->id, 'amount_cents' => 100, 'method' => PaymentMethod::cases()[0], 'received_on' => '2018-12-01', 'note' => '']);
        $edge = $this->anonymised('2018-12-25', 8);
        $refunded = $this->anonymised('2018-03-01', 8);
        Payment::query()->create(['booking_id' => $refunded->id, 'amount_cents' => -100, 'method' => PaymentMethod::cases()[0], 'received_on' => '2019-01-02', 'note' => '']);
        $known = $this->booking($this->tripOn('2010-01-01'), status: BookingStatus::Paid);

        $this->assertSame(1, $this->purge('bookings_expired'));
        $this->assertEqualsCanonicalizing([$edge->id, $refunded->id, $known->id], Booking::query()->pluck('id')->all());
        $this->assertSame([$refunded->id], Payment::query()->pluck('booking_id')->all());
    }

    public function test_an_unused_account_goes_unless_its_person_is_still_active(): void
    {
        $this->account('oud@example.com', '2024-12-27');
        $this->account('grens@example.com', '2024-12-28');
        $this->account('reiziger@example.com', '2020-01-01');
        $this->personSince('2026-12-01', ['email' => 'Reiziger@example.com']);
        // A person who is past the term too does not keep the account.
        $this->account('beide@example.com', '2020-01-01');
        $this->personSince('2020-01-01', ['email' => 'beide@example.com']);

        $this->assertSame(2, $this->purge('traveller_accounts'));
        $this->assertEqualsCanonicalizing(['grens@example.com', 'reiziger@example.com'], CustomerAccount::query()->pluck('email')->all());
    }

    public function test_the_terms_follow_the_settings_and_the_switch_pauses_every_rule(): void
    {
        $person = $this->personSince('2026-01-01');
        $this->booking($this->tripOn('2026-10-01'), $person);
        $this->cancelled('2020-01-01 10:00');
        $this->account('oud@example.com', '2020-01-01');
        $this->setting('retention_special_months', 12);
        $this->assertSame(0, $this->rule('persons_special')->count(CarbonImmutable::now()));
        $this->setting('retention_special_months', 2);
        $this->assertSame(1, $this->rule('persons_special')->count(CarbonImmutable::now()));

        $this->setting('retention_enabled', false);
        $command = $this->artisan('retention:run', ['--if-enabled' => true]);
        $this->assertInstanceOf(PendingCommand::class, $command);
        $command->assertSuccessful()->run();
        $this->assertTrue($person->refresh()->hasBlock(PersonBlock::Health));
        $this->assertSame(2, Booking::query()->count());
        $this->assertSame(1, CustomerAccount::query()->count());
    }

    public function test_a_change_during_the_round_is_seen_under_the_lock(): void
    {
        $first = $this->personSince('2024-01-01');
        $second = $this->personSince('2024-01-01');
        [$one, $other] = $first->id < $second->id ? [$first, $second] : [$second, $first];
        $candidates = DB::table('persons')->select('id')->where('last_activity_at', '<', '2025-01-01');
        $handled = [];

        // Both are found in one batch; while the first is handled, the second gets a new booking (activity).
        $done = $this->app->make(RecordPurger::class)->purge('test', 'persons', $candidates, function (string $id) use (&$handled, $other): bool {
            $handled[] = $id;
            Person::query()->whereKey($other->id)->toBase()->update(['last_activity_at' => now()]);

            return true;
        });

        $this->assertSame(1, $done);
        $this->assertSame([$one->id], $handled);
    }

    public function test_a_round_with_a_spent_budget_stops_and_the_next_one_takes_the_rest(): void
    {
        $this->personSince('2020-01-01');
        $runner = $this->app->make(RetentionRunner::class);

        $stopped = $runner->run(RetentionRun::TRIGGER_MANUAL, seconds: 0);
        $this->assertSame([0, false], [$stopped->counts['persons_inactive'], $stopped->failed]);
        $this->assertNotNull($stopped->finished_at);

        $this->assertSame(1, $runner->run(RetentionRun::TRIGGER_SCHEDULE)->counts['persons_inactive']);
    }

    public function test_a_failing_record_is_rolled_back_and_the_others_go_on(): void
    {
        foreach (range(1, 3) as $ignored) {
            $this->personSince('2024-01-01');
        }
        $broken = Person::query()->orderBy('id')->firstOrFail()->id;
        $candidates = DB::table('persons')->select('id')->whereNull('anonymized_at');

        try {
            $this->app->make(RecordPurger::class)->purge('test', 'persons', $candidates, function (string $id) use ($broken): bool {
                Person::query()->whereKey($id)->toBase()->update(['anonymized_at' => now()]);
                throw_if($id === $broken, new RuntimeException('kapot'));

                return true;
            });
            $this->fail('The failure must be reported.');
        } catch (RetentionPartlyFailed $partly) {
            $this->assertSame([2, 1], [$partly->done, $partly->failed]);
        }
        $this->assertSame([$broken], Person::query()->whereNull('anonymized_at')->pluck('id')->all());
    }

    private function register(string $email): Person
    {
        return $this->app->make(PersonRegistry::class)->register(
            ['first_names' => 'Johanna Maria', 'last_name' => 'de Vries', 'email' => $email],
            ['identity_data' => ['birth_date' => '2001-02-03', 'document_number' => 'ZZ9999999']],
        );
    }
}
