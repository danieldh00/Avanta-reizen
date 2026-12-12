<?php

namespace Tests\Feature\Captcha;

use App\Domains\Captcha\CaptchaOutcome;
use App\Domains\Captcha\CaptchaSettings;
use App\Domains\Captcha\CaptchaVerifier;
use App\Domains\Identity\Role;
use App\Domains\Identity\SecuritySettings;
use App\Domains\Identity\User;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * The captcha on public forms: the verifier for form endpoints and the status and secret check in Beheer.
 */
class CaptchaTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private const SITE_KEY = '6LabcdefghijklmnopqrstuvwxyzABCDEFGHIJ12';

    private const VERIFY = 'https://www.google.com/recaptcha/api/siteverify';

    /**
     * @param  array<string, mixed>  $values
     */
    private function configure(array $values = []): void
    {
        $registry = app(SettingsRegistry::class);
        $group = $registry->group('toegang');
        $this->assertNotNull($group);
        $section = $group->section('captcha');
        $this->assertNotNull($section);
        app(SettingsService::class)->update($group, $section, $values + [
            CaptchaSettings::ENABLED => true,
            CaptchaSettings::SITE_KEY => self::SITE_KEY,
            CaptchaSettings::SECRET => 'geheime-sleutel-van-google',
        ], null);
    }

    private function verifier(): CaptchaVerifier
    {
        return app(CaptchaVerifier::class);
    }

    public function test_without_switch_or_keys_nothing_is_checked(): void
    {
        Http::fake();
        $this->assertFalse($this->verifier()->active());
        $this->assertSame('', $this->verifier()->siteKey());
        $result = $this->verifier()->verify(null, 'contact');
        $this->assertTrue($result->passed);
        $this->assertNull($result->outcome);
        Http::assertNothingSent();

        // A switch without a secret is not enough either.
        $this->configure([CaptchaSettings::SECRET => '']);
        $this->assertSame([SecuritySettings::TWO_FACTOR_REQUIRED_FOR], array_map(
            fn ($field) => $field->key,
            app(SettingsRegistry::class)->group('toegang')?->section('tweestaps')->fields ?? [],
        ));
        $this->assertFalse($this->verifier()->active());
    }

    public function test_a_good_token_passes_and_google_gets_the_plain_address(): void
    {
        $this->configure();
        Http::fake([self::VERIFY => Http::response(['success' => true, 'action' => 'aanmelden', 'score' => 0.9])]);

        $result = $this->verifier()->verify(' token ', 'aanmelden', '::ffff:192.0.2.10');

        $this->assertTrue($result->passed);
        $this->assertSame(CaptchaOutcome::Passed, $result->outcome);
        $this->assertSame(self::SITE_KEY, $this->verifier()->siteKey());
        Http::assertSent(fn (ClientRequest $request): bool => $request['secret'] === 'geheime-sleutel-van-google'
            && $request['response'] === 'token' && $request['remoteip'] === '192.0.2.10');
        $recent = $this->verifier()->recent();
        $this->assertCount(1, $recent);
        $this->assertSame(['aanmelden', 'ok', 0.9], [$recent[0]['action'], $recent[0]['outcome'], $recent[0]['score']]);
        $this->assertArrayNotHasKey('token', $recent[0]);
    }

    public function test_refused_tokens_get_a_message_for_the_visitor(): void
    {
        $this->configure([CaptchaSettings::MIN_SCORE => '0.7']);
        Http::fakeSequence(self::VERIFY)
            ->push(['success' => false, 'error-codes' => ['timeout-or-duplicate']])
            ->push(['success' => true, 'action' => 'contact', 'score' => 0.9])
            ->push(['success' => true, 'action' => 'aanmelden', 'score' => 0.5])
            ->push(['success' => true, 'action' => 'aanmelden']);

        $missing = $this->verifier()->verify('', 'aanmelden');
        $this->assertFalse($missing->passed);
        $this->assertSame(CaptchaOutcome::Missing, $missing->outcome);
        $this->assertSame(CaptchaOutcome::Missing->visitorMessage(), $missing->message);
        $this->assertSame(CaptchaOutcome::Missing, $this->verifier()->verify(str_repeat('a', 4097), 'aanmelden')->outcome);

        $this->assertSame(CaptchaOutcome::Failed, $this->verifier()->verify('t', 'aanmelden')->outcome);
        $this->assertSame(CaptchaOutcome::WrongAction, $this->verifier()->verify('t', 'aanmelden')->outcome);
        $low = $this->verifier()->verify('t', 'aanmelden');
        $this->assertSame(CaptchaOutcome::LowScore, $low->outcome);
        $this->assertFalse($low->unavailable);
        $this->assertSame(CaptchaOutcome::LowScore, $this->verifier()->verify('t', 'aanmelden')->outcome);

        $recent = $this->verifier()->recent();
        $this->assertSame(0.5, $recent[1]['score']);
        $this->assertNull($recent[0]['score']);
    }

    public function test_google_unreachable_or_a_wrong_secret_follows_the_setting(): void
    {
        $this->configure();
        Http::fakeSequence(self::VERIFY)
            ->pushStatus(500)
            ->push(['success' => false, 'error-codes' => ['invalid-input-secret']])
            ->pushStatus(503);

        $allowed = $this->verifier()->verify('t', 'contact');
        $this->assertTrue($allowed->passed);
        $this->assertSame(CaptchaOutcome::Unreachable, $allowed->outcome);
        $this->assertSame(CaptchaOutcome::Misconfigured, $this->verifier()->verify('t', 'contact')->outcome);

        $this->configure([CaptchaSettings::ON_UNREACHABLE => 'block']);
        $blocked = $this->verifier()->verify('t', 'onbekend-formulier');
        $this->assertFalse($blocked->passed);
        $this->assertTrue($blocked->unavailable);
        $this->assertSame('onbekend', $this->verifier()->recent()[0]['action']);
    }

    public function test_the_recent_list_keeps_twenty(): void
    {
        $this->configure();
        for ($i = 0; $i < 25; $i++) {
            $this->verifier()->verify('', 'contact');
        }
        $this->assertCount(20, $this->verifier()->recent());
    }

    public function test_beheer_shows_the_status_and_checks_the_secret(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/captcha')
            ->assertOk()->assertExactJson(['active' => false, 'recent' => []]);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')
            ->assertOk()->assertJsonPath('result', 'not_set');

        $this->configure();
        $this->verifier()->verify('', 'aanmelden');
        $response = $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/captcha');
        $response->assertOk()
            ->assertJsonPath('active', true)
            ->assertJsonPath('recent.0.form', 'aanmelden')
            ->assertJsonPath('recent.0.outcome', 'missing')
            ->assertJsonPath('recent.0.label', CaptchaOutcome::Missing->label());
        // The contract has a score; an event without one (null) fits every type.
        ApiContract::assertMatches($response, 'captcha.status');

        Http::fakeSequence(self::VERIFY)
            ->push(['success' => false, 'error-codes' => ['invalid-input-response']])
            ->push(['success' => false, 'error-codes' => ['invalid-input-secret']])
            ->pushStatus(500);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')
            ->assertOk()->assertJsonPath('result', 'ok');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')
            ->assertOk()->assertJsonPath('result', 'invalid');
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')
            ->assertOk()->assertJsonPath('result', 'unreachable');
    }

    public function test_beheer_needs_a_session_and_the_right_systeem_and_the_check_is_throttled(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/captcha')->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/captcha')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')->assertForbidden();

        $admin = User::factory()->role(Role::Administrator)->create();
        for ($i = 0; $i < 10; $i++) {
            $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')->assertOk();
        }
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->postJson('/api/beheer/captcha/controleren')->assertTooManyRequests();
    }
}
