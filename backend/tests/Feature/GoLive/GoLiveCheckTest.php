<?php

namespace Tests\Feature\GoLive;

use App\Domains\Captcha\CaptchaSettings;
use App\Domains\GoLive\GoLiveCheck;
use App\Domains\GoLive\GoLiveChecklist;
use App\Domains\GoLive\GoLiveState;
use App\Domains\Identity\Role;
use App\Domains\Identity\SecuritySettings;
use App\Domains\Identity\User;
use App\Domains\Monitoring\MonitorRunner;
use App\Domains\Payments\PaymentSettings;
use App\Domains\Seo\SeoSettings;
use App\Domains\Settings\OrganisationSettings;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Support\ApiContract;
use Tests\TestCase;

/**
 * Beheer > Livegang-controle: the lines of the domains, their state on the current settings and the rights.
 */
class GoLiveCheckTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    protected function setUp(): void
    {
        parent::setUp();
        // Server tasks have their own test; without any, their line is ready.
        config(['host-tasks.tasks' => []]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function set(string $group, string $section, array $values): void
    {
        $definition = app(SettingsRegistry::class)->group($group);
        $this->assertNotNull($definition);
        $part = $definition->section($section);
        $this->assertNotNull($part);
        app(SettingsService::class)->update($definition, $part, $values, null);
    }

    /**
     * @return array<string, string> label => state
     */
    private function states(User $user): array
    {
        $response = $this->actingAs($user)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')->assertOk();
        /** @var list<array{checks: list<array{label: string, state: string}>}> $groups */
        $groups = $response->json('groups');
        $states = [];
        foreach ($groups as $group) {
            foreach ($group['checks'] as $check) {
                $states[$check['label']] = $check['state'];
            }
        }

        return $states;
    }

    public function test_a_fresh_installation_shows_what_is_still_open(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();
        User::factory()->role(Role::Editor)->create();
        User::factory()->role(Role::Office)->create(['blocked_at' => now()]);

        $response = $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')
            ->assertOk()
            ->assertJsonPath('open', 10)
            ->assertJsonPath('groups.0.title', 'Server')
            ->assertJsonPath('groups.1.title', 'Toegang en beveiliging')
            ->assertJsonPath('groups.2.title', 'Mail')
            ->assertJsonPath('groups.3.title', 'Betalen')
            ->assertJsonPath('groups.4.title', 'Bewaking en back-up')
            ->assertJsonPath('groups.5.title', 'Website')
            ->assertJsonPath('groups.6.title', 'Vindbaarheid')
            ->assertJsonPath('groups.1.checks.1.detail', '1 actieve gebruiker met rol beheerder, kantoor of reisleider heeft geen tweestapsverificatie.')
            ->assertJsonPath('groups.1.checks.1.href', '/app/gebruikers')
            ->assertJsonPath('groups.1.checks.0.state_label', 'Open');
        ApiContract::assertMatches($response, 'golive.show');
        $this->assertSame([
            'Servertaken gedaan' => 'klaar',
            'Cache' => 'klaar',
            'Captcha op de formulieren' => 'open',
            'Iedereen met bijzondere gegevens heeft tweestapsverificatie' => 'open',
            'Tweestapsverificatie verplicht' => 'open',
            'Mailserver en afzender' => 'open',
            'Mollie op de live-sleutel' => 'handmatig',
            'Bewaking aan' => 'klaar',
            'Meldadres voor storingen' => 'open',
            'Heartbeat naar een externe dienst' => 'open',
            'Bewaking zonder ernstige problemen' => 'open',
            'Back-up en hersteltest' => 'open',
            'Balk "in ontwikkeling" uit' => 'open',
            'Basisadres is het productiedomein' => 'klaar',
            'Zoekmachines toegelaten (als laatste stap)' => 'open',
        ], $this->states($admin));
    }

    public function test_lines_turn_ready_when_the_settings_are_done(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create([
            'two_factor_secret' => 'versleuteld',
            'two_factor_confirmed_at' => now(),
        ]);
        User::factory()->role(Role::TripLeader)->count(2)->create();
        $this->assertSame('open', $this->states($admin)['Iedereen met bijzondere gegevens heeft tweestapsverificatie']);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')
            ->assertJsonPath('groups.1.checks.1.detail', '2 actieve gebruikers met rol beheerder, kantoor of reisleider hebben geen tweestapsverificatie.');
        User::query()->where('role', Role::TripLeader->value)->update(['blocked_at' => now()]);

        $this->set('toegang', 'tweestaps', [SecuritySettings::TWO_FACTOR_REQUIRED_FOR => 'gegevens']);
        $this->set('toegang', 'captcha', [
            CaptchaSettings::ENABLED => true,
            CaptchaSettings::SITE_KEY => '6LabcdefghijklmnopqrstuvwxyzABCDEFGHIJ12',
            CaptchaSettings::SECRET => 'geheime-sleutel',
        ]);
        $this->set('organisatie', 'ontwikkeling', [OrganisationSettings::DEV_BANNER => false]);
        $this->set('vindbaarheid', 'zoekmachines', [SeoSettings::INDEXING => true]);
        $this->set('e-mail', 'mailserver', ['mail_host' => 'smtp.example.nl', 'mail_from_address' => 'info@example.nl']);
        $this->set('systeem', 'bewaking', ['monitor_email' => 'beheer@example.org', 'monitor_heartbeat_url' => 'https://example.org/ping']);
        $this->set('betalingen', 'online', [PaymentSettings::MOLLIE_ENABLED => true, PaymentSettings::MOLLIE_KEY => 'test_'.str_repeat('a', 30)]);
        $round = fn (string $backup) => Cache::forever(MonitorRunner::RESULTS_KEY, ['checked_at' => now()->toIso8601String(), 'checks' => [['key' => 'back-up', 'label' => 'Back-up', 'state' => $backup, 'message' => 'Laatste back-up: vandaag.']]]);
        $round('warn');
        $this->assertSame(['Mollie op de live-sleutel', 'Back-up en hersteltest'], array_keys($this->states($admin), 'open', true));
        $this->set('betalingen', 'online', [PaymentSettings::MOLLIE_KEY => 'live_'.str_repeat('a', 30)]);
        $round('ok');

        $states = $this->states($admin);
        $this->assertSame(['klaar'], array_values(array_unique($states)));
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')
            ->assertJsonPath('open', 0)
            ->assertJsonPath('groups.1.checks.2.detail', 'Verplicht voor rollen met toegang tot bijzondere gegevens.');

        $this->set('toegang', 'tweestaps', [SecuritySettings::TWO_FACTOR_REQUIRED_FOR => 'iedereen']);
        $this->set('vindbaarheid', 'zoekmachines', [SeoSettings::SITE_URL => 'https://test.example.com']);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')
            ->assertJsonPath('open', 1)
            ->assertJsonPath('groups.1.checks.2.detail', 'Verplicht voor iedereen.')
            ->assertJsonPath('groups.6.checks.0.detail', 'Nu test.example.com; zet het op de dag van de overstap op https://www.avantareizen.nl.');
    }

    public function test_the_file_cache_driver_is_an_open_line(): void
    {
        $admin = User::factory()->role(Role::Administrator)->create();

        config(['cache.default' => 'file']);
        $this->assertSame('open', $this->states($admin)['Cache']);

        config(['cache.default' => 'database']);
        $this->assertSame('klaar', $this->states($admin)['Cache']);
    }

    public function test_other_domains_add_lines_and_groups_with_the_same_title_are_joined(): void
    {
        $checklist = new GoLiveChecklist;
        $checklist
            ->add('Later', 50, fn (): array => [new GoLiveCheck('HSTS', GoLiveState::Later, 'Na een stabiele periode.')])
            ->add('Eerst', 10, fn (): array => [GoLiveCheck::when(false, 'A', 'klaar', 'open', null, GoLiveState::Manual)])
            ->add('Later', 50, fn (): array => [GoLiveCheck::when(true, 'B', 'klaar', 'open')]);

        $groups = $checklist->run();

        $this->assertSame(['Eerst', 'Later'], array_column($groups, 'title'));
        $this->assertSame(GoLiveState::Manual, $groups[0]['checks'][0]->state);
        $this->assertSame(['HSTS', 'B'], array_map(fn (GoLiveCheck $check): string => $check->label, $groups[1]['checks']));
        $this->assertSame('Zelf controleren', GoLiveState::Manual->label());
        $this->assertSame('Later', GoLiveState::Later->label());
        $this->assertSame('Klaar', GoLiveState::Ready->label());
    }

    public function test_the_check_needs_a_session_and_the_right_systeem(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')->assertUnauthorized();
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/beheer/livegang')->assertForbidden();
    }
}
