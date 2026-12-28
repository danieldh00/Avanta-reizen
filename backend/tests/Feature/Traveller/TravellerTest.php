<?php

namespace Tests\Feature\Traveller;

use App\Domains\Audit\AuditEntry;
use App\Domains\Bookings\Booking;
use App\Domains\Bookings\BookingStatus;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Payments\Payment;
use App\Domains\Payments\PaymentMethod;
use App\Domains\Traveller\CustomerAccount;
use App\Domains\Traveller\CustomerSession;
use App\Domains\Traveller\CustomerToken;
use App\Domains\Traveller\TravellerNotification;
use App\Domains\Traveller\TravellerSessions;
use App\Domains\Traveller\TravellerTokens;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Bookings\BookingsTestCase;
use Tests\Support\ApiContract;

/**
 * The traveller account: registering without revealing accounts, confirming with link and password, logging in and
 * out with an own cookie apart from the staff session, forgotten password, the code by e-mail for sensitive actions,
 * "Mijn reizen" without personal data from bookings, and the Excel export.
 */
class TravellerTest extends BookingsTestCase
{
    private const PASSWORD = 'een-lang-wachtwoord-12';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    private function send(string $method, string $url, array $data = [], ?string $cookie = null): TestResponse
    {
        $request = $this->withHeaders(self::SPA_ORIGIN);
        if ($cookie !== null) {
            $request = $request->withCredentials()->withUnencryptedCookie(TravellerSessions::COOKIE, $cookie);
        }

        return $request->json($method, $url, $data);
    }

    /** Logs in through the API and gives the cookie token. */
    private function login(string $email = 'anne@example.com'): string
    {
        $response = $this->send('POST', '/api/reiziger/inloggen', ['email' => $email, 'password' => self::PASSWORD])->assertOk();
        $cookie = $response->getCookie(TravellerSessions::COOKIE, false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());

        return (string) $cookie->getValue();
    }

    private function verified(string $email = 'anne@example.com'): CustomerAccount
    {
        $account = CustomerAccount::query()->create(['email' => $email, 'password' => self::PASSWORD]);
        $account->forceFill(['verified_at' => now()])->save();

        return $account;
    }

    /** The secret of the last mail of a kind sent to the account. */
    private function lastSecret(CustomerAccount $account, string $kind): string
    {
        $secret = '';
        Notification::assertSentTo($account, TravellerNotification::class, function (TravellerNotification $mail) use ($kind, &$secret): bool {
            if ($mail->kind === $kind) {
                $secret = $mail->secret;
            }

            return $mail->kind === $kind;
        });

        return $secret;
    }

    public function test_registering_always_gives_the_same_answer_and_the_right_mail(): void
    {
        Notification::fake();
        $new = $this->send('POST', '/api/reiziger/registreren', ['email' => 'Anne@Example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();
        $account = CustomerAccount::query()->where('email', 'anne@example.com')->firstOrFail();
        Notification::assertSentTo($account, TravellerNotification::class, fn (TravellerNotification $mail): bool => $mail->kind === 'bevestigen' && ! $mail->repeat);
        $this->assertNull($account->verified_at);
        $this->assertNotSame(self::PASSWORD, $account->password);

        // Unconfirmed address again: a new link, the account (and its password) stays.
        $old = $account->password;
        $again = $this->send('POST', '/api/reiziger/registreren', ['email' => 'anne@example.com', 'password' => 'een-ander-wachtwoord-34', 'password_confirmation' => 'een-ander-wachtwoord-34']);
        $this->assertSame($new->json('message'), $again->json('message'));
        Notification::assertSentToTimes($account, TravellerNotification::class, 2);
        $this->assertSame($old, $account->fresh()?->password);

        // Confirmed address: a mail without link.
        $confirmed = $this->verified('bea@example.com');
        $third = $this->send('POST', '/api/reiziger/registreren', ['email' => 'bea@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        $this->assertSame($new->json('message'), $third->json('message'));
        Notification::assertSentTo($confirmed, TravellerNotification::class, fn (TravellerNotification $mail): bool => $mail->kind === 'bestaat' && $mail->secret === '');
    }

    public function test_a_known_address_costs_the_same_hashing_work_as_a_new_one(): void
    {
        Notification::fake();
        $confirmed = $this->verified('bea@example.com');
        Hash::shouldReceive('make')->once()->andReturn('x');
        $this->send('POST', '/api/reiziger/registreren', ['email' => $confirmed->email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();
    }

    public function test_the_password_and_address_are_checked_and_mails_are_limited_per_hour(): void
    {
        Notification::fake();
        $this->send('POST', '/api/reiziger/registreren', ['email' => 'geen-adres', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertJsonValidationErrors(['email']);
        $this->send('POST', '/api/reiziger/registreren', ['email' => 'a@example.com', 'password' => 'kort', 'password_confirmation' => 'kort'])->assertJsonValidationErrors(['password']);
        $this->send('POST', '/api/reiziger/registreren', ['email' => 'a@example.com', 'password' => self::PASSWORD, 'password_confirmation' => 'anders'])->assertJsonValidationErrors(['password']);

        // The route counts per address and IP: three in 15 minutes, then 429.
        for ($index = 0; $index < 3; $index++) {
            $this->send('POST', '/api/reiziger/registreren', ['email' => 'b@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk();
        }
        $this->send('POST', '/api/reiziger/registreren', ['email' => 'b@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertStatus(429);
        $account = CustomerAccount::query()->where('email', 'b@example.com')->firstOrFail();
        Notification::assertSentToTimes($account, TravellerNotification::class, 3);
        // Whatever the route lets through, an account never gets more than three links per hour.
        $this->assertSame('', app(TravellerTokens::class)->createLink($account, 'bevestigen'));
        $this->assertNotSame('', app(TravellerTokens::class)->createLink($account, 'herstellen'));
    }

    public function test_a_link_confirms_only_with_the_password_and_works_once(): void
    {
        Notification::fake();
        $this->send('POST', '/api/reiziger/registreren', ['email' => 'anne@example.com', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD]);
        $account = CustomerAccount::query()->firstOrFail();
        $token = $this->lastSecret($account, 'bevestigen');

        $this->send('POST', '/api/reiziger/inloggen', ['email' => 'anne@example.com', 'password' => self::PASSWORD])->assertJsonValidationErrors(['email']);
        $this->send('POST', '/api/reiziger/bevestigen', ['token' => $token, 'password' => 'fout-wachtwoord-123'])->assertJsonValidationErrors(['password']);
        $this->assertNull($account->fresh()?->verified_at);
        $this->send('POST', '/api/reiziger/bevestigen', ['token' => 'x', 'password' => self::PASSWORD])->assertJsonValidationErrors(['password']);

        $response = $this->send('POST', '/api/reiziger/bevestigen', ['token' => $token, 'password' => self::PASSWORD])->assertOk();
        $this->assertNotNull($response->getCookie(TravellerSessions::COOKIE, false));
        $this->assertNotNull($account->fresh()?->verified_at);
        $this->send('POST', '/api/reiziger/bevestigen', ['token' => $token, 'password' => self::PASSWORD])->assertJsonValidationErrors(['password']);
        $this->assertTrue(AuditEntry::query()->where('action', 'traveller.confirmed')->exists());
    }

    public function test_logging_in_and_out_with_an_own_cookie(): void
    {
        $this->verified();
        $this->send('POST', '/api/reiziger/inloggen', ['email' => 'anne@example.com', 'password' => 'fout-wachtwoord-123'])->assertJsonValidationErrors(['email']);
        $this->send('POST', '/api/reiziger/inloggen', ['email' => 'niemand@example.com', 'password' => self::PASSWORD])->assertJsonValidationErrors(['email']);

        $token = $this->login('Anne@Example.com');
        $this->assertSame(1, CustomerSession::query()->count());
        $this->assertNotSame($token, CustomerSession::query()->firstOrFail()->token_hash);
        $me = $this->send('GET', '/api/reiziger/ik', [], $token)->assertOk();
        ApiContract::assertMatches($me, 'traveller.me');
        $me->assertJsonPath('email', 'anne@example.com')->assertJsonPath('step_up_until', null);

        $this->send('POST', '/api/reiziger/uitloggen', [], $token)->assertOk();
        $this->assertSame(0, CustomerSession::query()->count());
        $this->send('GET', '/api/reiziger/ik', [], $token)->assertUnauthorized();
    }

    /** Production keeps sessions in the database: writing the staff session must not see the traveller as its user. */
    public function test_the_account_works_with_sessions_in_the_database(): void
    {
        config(['session.driver' => 'database']);
        $this->verified();
        $response = $this->send('POST', '/api/reiziger/inloggen', ['email' => 'anne@example.com', 'password' => self::PASSWORD])->assertOk();
        $token = (string) $response->getCookie(TravellerSessions::COOKIE, false)?->getValue();
        $sessionCookie = config()->string('session.cookie');
        $this->assertSame(1, DB::table('sessions')->count());

        foreach ([['GET', 'ik'], ['GET', 'reizen'], ['POST', 'uitloggen']] as [$method, $path]) {
            // Like a browser: the staff session cookie goes along, so its row is written again. Every real request also
            // resolves the default guard anew; the test application would keep the one of the login.
            $this->withUnencryptedCookie($sessionCookie, (string) $response->getCookie($sessionCookie, false)?->getValue());
            $this->app->forgetInstance('auth.driver');
            $this->send($method, '/api/reiziger/'.$path, [], $token)->assertOk();
        }
        $this->assertSame([null], DB::table('sessions')->pluck('user_id')->all());
    }

    public function test_the_limit_counts_per_account_behind_one_address(): void
    {
        $this->verified();
        $this->verified('bea@example.com');
        $anne = $this->login();
        $bea = $this->login('bea@example.com');
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->send('POST', '/api/reiziger/code/controleren', ['code' => '000000'], $anne)->assertUnprocessable();
        }
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => '000000'], $anne)->assertTooManyRequests();
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => '000000'], $bea)->assertUnprocessable();
    }

    public function test_staff_and_travellers_are_apart(): void
    {
        $account = $this->verified();
        $token = $this->login();
        // The traveller cookie opens no staff route.
        $this->withHeaders(self::SPA_ORIGIN)->withCredentials()->withUnencryptedCookie(TravellerSessions::COOKIE, $token)->getJson('/api/user')->assertUnauthorized();
        $this->assertSame($account->id, CustomerSession::query()->firstOrFail()->account_id);

        // A staff session opens no traveller route.
        $this->unencryptedCookies = [];
        $this->actingAs(User::factory()->role(Role::Administrator)->create())->withHeaders(self::SPA_ORIGIN)->getJson('/api/reiziger/ik')->assertUnauthorized();
        $this->getJson('/api/reiziger/reizen')->assertUnauthorized();
        $this->getJson('/api/reiziger/gegevens.xlsx')->assertUnauthorized();
    }

    public function test_sessions_end_when_idle_expired_or_not_confirmed(): void
    {
        $account = $this->verified();
        $token = $this->login();
        CustomerSession::query()->update(['last_seen_at' => now()->subHours(9)]);
        $this->send('GET', '/api/reiziger/ik', [], $token)->assertUnauthorized();

        $token = $this->login();
        CustomerSession::query()->update(['expires_at' => now()->subMinute()]);
        $this->send('GET', '/api/reiziger/ik', [], $token)->assertUnauthorized();

        $token = $this->login();
        $account->forceFill(['verified_at' => null])->save();
        $this->send('GET', '/api/reiziger/ik', [], $token)->assertUnauthorized();
    }

    public function test_forgotten_password_gives_the_same_answer_and_ends_every_session(): void
    {
        Notification::fake();
        $account = $this->verified();
        $token = $this->login();
        $known = $this->send('POST', '/api/reiziger/wachtwoord-vergeten', ['email' => 'anne@example.com'])->assertOk();
        $unknown = $this->send('POST', '/api/reiziger/wachtwoord-vergeten', ['email' => 'niemand@example.com'])->assertOk();
        $this->assertSame($known->json('message'), $unknown->json('message'));
        $link = $this->lastSecret($account, 'herstellen');

        $this->send('POST', '/api/reiziger/wachtwoord-herstellen', ['token' => $link, 'password' => 'kort', 'password_confirmation' => 'kort'])->assertJsonValidationErrors(['password']);
        $this->send('POST', '/api/reiziger/wachtwoord-herstellen', ['token' => $link, 'password' => 'nieuw-wachtwoord-5678', 'password_confirmation' => 'nieuw-wachtwoord-5678'])->assertOk();
        $this->send('POST', '/api/reiziger/wachtwoord-herstellen', ['token' => $link, 'password' => 'nog-een-wachtwoord-91', 'password_confirmation' => 'nog-een-wachtwoord-91'])->assertJsonValidationErrors(['password']);

        $this->send('GET', '/api/reiziger/ik', [], $token)->assertUnauthorized();
        $this->send('POST', '/api/reiziger/inloggen', ['email' => 'anne@example.com', 'password' => self::PASSWORD])->assertJsonValidationErrors(['email']);
        $this->send('POST', '/api/reiziger/inloggen', ['email' => 'anne@example.com', 'password' => 'nieuw-wachtwoord-5678'])->assertOk();
        Notification::assertSentTo($account, TravellerNotification::class, fn (TravellerNotification $mail): bool => $mail->kind === 'wachtwoord');
    }

    public function test_a_group_behind_one_address_can_confirm_and_reset_more_than_twenty_times(): void
    {
        for ($attempt = 0; $attempt < 25; $attempt++) {
            $this->send('POST', '/api/reiziger/bevestigen', ['token' => 'x'.$attempt, 'password' => self::PASSWORD])->assertJsonValidationErrors(['password']);
        }
    }

    public function test_sensitive_actions_need_the_code_by_email(): void
    {
        Notification::fake();
        $account = $this->verified();
        $token = $this->login();

        $this->send('GET', '/api/reiziger/gegevens.xlsx', [], $token)->assertForbidden()->assertJsonPath('step_up', true);
        $this->send('PUT', '/api/reiziger/wachtwoord', ['current_password' => self::PASSWORD, 'password' => 'nieuw-wachtwoord-5678', 'password_confirmation' => 'nieuw-wachtwoord-5678'], $token)
            ->assertForbidden()->assertJsonPath('step_up', true);
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => '123456'], $token)->assertUnprocessable();

        $this->send('POST', '/api/reiziger/code', [], $token)->assertOk();
        $code = $this->lastSecret($account, 'code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => $wrong], $token)->assertUnprocessable();
        $this->send('GET', '/api/reiziger/gegevens.xlsx', [], $token)->assertForbidden();
        $ok = $this->send('POST', '/api/reiziger/code/controleren', ['code' => substr($code, 0, 3).' '.substr($code, 3)], $token)->assertOk();
        $this->assertNotNull($ok->json('step_up_until'));
        $this->send('GET', '/api/reiziger/ik', [], $token)->assertJsonPath('step_up_until', $ok->json('step_up_until'));
        // A used code does not work twice.
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => $code], $token)->assertUnprocessable();
    }

    public function test_a_code_is_used_up_after_five_wrong_attempts_and_three_are_allowed_per_hour(): void
    {
        Notification::fake();
        $account = $this->verified();
        $token = $this->login();
        $this->send('POST', '/api/reiziger/code', [], $token)->assertOk();
        $code = $this->lastSecret($account, 'code');
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->send('POST', '/api/reiziger/code/controleren', ['code' => $wrong], $token)->assertUnprocessable();
        }
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => $code], $token)->assertUnprocessable();

        $this->send('POST', '/api/reiziger/code', [], $token)->assertOk();
        $this->send('POST', '/api/reiziger/code', [], $token)->assertOk();
        $this->send('POST', '/api/reiziger/code', [], $token)->assertStatus(429);
        $this->assertSame(3, CustomerToken::query()->where('purpose', 'code')->count());
    }

    public function test_the_password_is_changed_after_the_code_and_other_sessions_end(): void
    {
        Notification::fake();
        $account = $this->verified();
        $first = $this->login();
        $second = $this->login();
        $this->send('POST', '/api/reiziger/code', [], $second)->assertOk();
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => $this->lastSecret($account, 'code')], $second)->assertOk();

        $this->send('PUT', '/api/reiziger/wachtwoord', ['current_password' => 'fout-wachtwoord-123', 'password' => 'nieuw-wachtwoord-5678', 'password_confirmation' => 'nieuw-wachtwoord-5678'], $second)
            ->assertJsonValidationErrors(['current_password']);
        $this->send('PUT', '/api/reiziger/wachtwoord', ['current_password' => self::PASSWORD, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD], $second)
            ->assertJsonValidationErrors(['password']);
        $this->send('PUT', '/api/reiziger/wachtwoord', ['current_password' => self::PASSWORD, 'password' => 'nieuw-wachtwoord-5678', 'password_confirmation' => 'nieuw-wachtwoord-5678'], $second)->assertOk();

        $this->send('GET', '/api/reiziger/ik', [], $first)->assertUnauthorized();
        $this->send('GET', '/api/reiziger/ik', [], $second)->assertOk();
        Notification::assertSentTo($account, TravellerNotification::class, fn (TravellerNotification $mail): bool => $mail->kind === 'wachtwoord');
        $this->assertTrue(AuditEntry::query()->where('action', 'traveller.password_changed')->exists());
    }

    public function test_my_trips_show_only_bookings_with_the_address_of_the_account_and_no_personal_data(): void
    {
        $this->verified('anne@example.com');
        $trip = $this->trip('Noorwegen', '2999-07-01', ['trip_code' => 'NO27']);
        $past = $this->trip('Schotland', '2020-07-01');
        $mine = $this->booking($trip, $this->person(['email' => 'Anne@example.com', 'last_name' => 'Geheim', 'mobile' => '0698765432']), BookingStatus::DepositPaid);
        $paid = $this->booking($past, $this->person(['email' => 'anne@example.com']), BookingStatus::Paid);
        $this->lines($mine, 90000, 20000);
        $this->lines($paid, 50000, 50000);
        $this->booking($trip, $this->person(['email' => 'iemand-anders@example.com']), BookingStatus::Paid);
        $erased = $this->person(['email' => 'anne@example.com']);
        $erased->forceFill(['anonymized_at' => now()])->save();
        $this->booking($trip, $erased);

        $response = $this->send('GET', '/api/reiziger/reizen', [], $this->login())->assertOk();
        ApiContract::assertMatches($response, 'traveller.trips');
        $response->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.reference', $mine->reference)
            ->assertJsonPath('items.0.trip_title', 'Noorwegen')
            ->assertJsonPath('items.0.status_label', 'Aanbetaald')
            ->assertJsonPath('items.0.payment', 'Aanbetaling ontvangen, restant nog te betalen')
            ->assertJsonPath('items.0.total_cents', 90000)
            ->assertJsonPath('items.0.paid_cents', 20000)
            ->assertJsonPath('items.0.balance_cents', 70000)
            ->assertJsonPath('items.1.trip_title', 'Schotland')
            ->assertJsonPath('items.1.payment', 'Betaald');
        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('Geheim', $content);
        $this->assertStringNotContainsString('0698765432', $content);
        $this->assertStringNotContainsString('@', $content);
    }

    public function test_the_payment_state_follows_the_payments_not_the_booking_status(): void
    {
        $this->verified();
        $person = $this->person(['email' => 'anne@example.com']);
        // Paid online, the office has not confirmed the booking yet; partly paid; no price yet; cancelled after paying.
        $this->lines($this->booking($this->trip('A', '2999-07-04'), $person), 60000, 60000);
        $partly = $this->booking($this->trip('B', '2999-07-03'), $person, BookingStatus::Confirmed);
        $partly->forceFill(['deposit_cents' => 20000])->save();
        $this->lines($partly, 60000, 5000);
        $unpriced = $this->booking($this->trip('C', '2999-07-02'), $person);
        DB::table('booking_charges')->insert(['id' => (string) Str::uuid(), 'booking_id' => $unpriced->id, 'kind' => 'boekingskosten', 'description' => 'Boekingskosten', 'amount_cents' => 1500]);
        $this->lines($this->booking($this->trip('D', '2999-07-01'), $person, BookingStatus::Cancelled), 60000, 60000);

        $items = $this->send('GET', '/api/reiziger/reizen', [], $this->login())->assertOk()->json('items');
        $this->assertIsArray($items);
        $this->assertSame(['Betaald', 'Deels betaald', '', ''], array_column($items, 'payment'));
        $this->assertSame([0, 55000, null, null], array_column($items, 'balance_cents'));
    }

    /** One price line and one payment. */
    private function lines(Booking $booking, int $total, int $paid): void
    {
        DB::table('booking_charges')->insert(['id' => (string) Str::uuid(), 'booking_id' => $booking->id, 'kind' => 'reissom', 'description' => 'Reissom', 'amount_cents' => $total]);
        Payment::query()->create(['booking_id' => $booking->id, 'amount_cents' => $paid, 'method' => PaymentMethod::cases()[0], 'received_on' => '2026-12-01']);
    }

    public function test_the_export_is_an_excel_file_after_the_code(): void
    {
        Notification::fake();
        $account = $this->verified();
        $trip = $this->trip('Noorwegen', '2999-07-01');
        $this->booking($trip, $this->person(['email' => 'anne@example.com', 'last_name' => 'Geheim']));
        $token = $this->login();
        $this->send('POST', '/api/reiziger/code', [], $token);
        $this->send('POST', '/api/reiziger/code/controleren', ['code' => $this->lastSecret($account, 'code')], $token)->assertOk();

        $response = $this->withHeaders(self::SPA_ORIGIN)->withCredentials()->withUnencryptedCookie(TravellerSessions::COOKIE, $token)->get('/api/reiziger/gegevens.xlsx')->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));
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
        $this->assertSame(['Account', 'Reizen'], array_keys($rows));
        $this->assertSame('anne@example.com', $rows['Account'][1][1]);
        $this->assertSame('Noorwegen', $rows['Reizen'][1][1]);
        $this->assertStringNotContainsString('Geheim', json_encode($rows) ?: '');
        $this->assertTrue(AuditEntry::query()->where('action', 'traveller.exported')->exists());
    }

    public function test_the_purge_removes_unconfirmed_accounts_after_seven_days_and_old_tokens(): void
    {
        $old = CustomerAccount::query()->create(['email' => 'oud@example.com', 'password' => self::PASSWORD]);
        $old->forceFill(['created_at' => now()->subDays(8)])->save();
        CustomerAccount::query()->create(['email' => 'nieuw@example.com', 'password' => self::PASSWORD]);
        $kept = $this->verified();
        $kept->forceFill(['created_at' => now()->subDays(30)])->save();
        $this->assertNotSame('', app(TravellerTokens::class)->createLink($kept, 'herstellen'));
        CustomerToken::query()->update(['expires_at' => now()->subDays(2)]);

        $this->assertSame(0, Artisan::call('traveller:purge'));

        $this->assertSame(['anne@example.com', 'nieuw@example.com'], CustomerAccount::query()->orderBy('email')->pluck('email')->all());
        $this->assertSame(0, CustomerToken::query()->count());
    }
}
