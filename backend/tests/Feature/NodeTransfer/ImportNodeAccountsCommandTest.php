<?php

namespace Tests\Feature\NodeTransfer;

use App\Domains\Audit\AuditEntry;
use App\Domains\Audit\AuditLog;
use App\Domains\Guides\Guide;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\NodeTransfer\NodeSettingKeys;
use App\Domains\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * avanta:import-node-accounts: users with password and two-factor and the stored settings of the previous CRM, taken
 * over one to one (docs/adr/0011). The document is what app/src/crm/export-accounts.js writes.
 */
class ImportNodeAccountsCommandTest extends TestCase
{
    use RefreshDatabase;

    /** The old app's hash of "Wachtwoord-1" (cost 2^10, to keep the test fast). */
    private const OLD_HASH = 'scrypt$1024$8$1$MDEyMzQ1Njc4OWFiY2RlZg$iOg4sO-I24GvjuTgT7ofec-HytYYNBRZYO64UgF_K7NjSQO3KJAqAQMt4lKyFYN76mVjx4mhabEQEPYbAvzf8Q';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function user(array $overrides = []): array
    {
        return $overrides + [
            'email' => 'Daniel@Example.com',
            'name' => 'Daniël',
            'role' => 'beheerder',
            'active' => true,
            'passwordHash' => self::OLD_HASH,
            'guideSlug' => null,
            'lastLoginAt' => '2026-12-01T10:00:00.000Z',
            'createdAt' => '2025-03-04T09:00:00.000Z',
            'twoFactor' => ['secret' => 'JBSWY3DPEHPK3PXP', 'confirmedAt' => '2026-11-20T08:00:00.000Z'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $users
     * @param  array<string, mixed>  $settings  previous key => value
     * @param  array<string, bool|string>  $options
     */
    private function run_(array $users, array $settings = [], array $options = []): int
    {
        $list = [];
        foreach ($settings as $key => $value) {
            $list[] = ['key' => $key, 'value' => $value];
        }
        $file = tempnam(sys_get_temp_dir(), 'transfer');
        $this->files[] = $file;
        file_put_contents($file, json_encode(['version' => 1, 'users' => $users, 'settings' => $list], JSON_THROW_ON_ERROR));

        return Artisan::call('avanta:import-node-accounts', ['--file' => $file] + $options);
    }

    public function test_a_user_is_taken_over_with_password_and_two_factor(): void
    {
        $this->assertSame(0, $this->run_([$this->user()]));

        $user = User::query()->where('email', 'daniel@example.com')->sole();
        $this->assertSame(Role::Administrator, $user->role);
        $this->assertSame('Daniël', $user->name);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNull($user->blocked_at);
        $this->assertSame(self::OLD_HASH, $user->password, 'the hash of the old app is kept until the first login');
        $this->assertTrue(Hash::check('Wachtwoord-1', $user->password));
        $this->assertTrue($user->hasTwoFactor());
        $this->assertSame('JBSWY3DPEHPK3PXP', decrypt((string) $user->two_factor_secret));
        $codes = decrypt((string) $user->two_factor_recovery_codes);
        $this->assertIsString($codes);
        $this->assertSame([], json_decode($codes, true));
        $this->assertSame('2026-12-01', $user->last_login_at?->toDateString());
        $entry = AuditEntry::query()->where('action', 'node_transfer.imported')->sole();
        $this->assertSame(1, $entry->metadata['created']);
        $this->assertStringNotContainsString('scrypt', (string) json_encode($entry->metadata));
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        $this->assertSame(0, $this->run_([$this->user()], ['seoIndexing' => true], ['--dry-run' => true]));

        $this->assertSame(0, User::query()->count());
        $this->assertFalse(app(SettingsService::class)->get('seo_indexing'));
        $this->assertSame(0, AuditEntry::query()->where('action', 'node_transfer.imported')->count());
        $output = Artisan::output();
        $this->assertStringContainsString('Droogloop', $output);
        $this->assertStringContainsString('1 zouden worden aangemaakt', $output);
    }

    public function test_an_existing_user_is_left_alone_unless_overwrite_is_given(): void
    {
        $existing = User::factory()->create(['email' => 'daniel@example.com', 'name' => 'Eigen naam']);
        $this->run_([$this->user()]);

        $this->assertSame('Eigen naam', $existing->refresh()->name);
        $this->assertStringContainsString('1 bestonden al', Artisan::output());

        $this->run_([$this->user()], [], ['--overwrite' => true]);
        $this->assertSame('Daniël', $existing->refresh()->name);
        $this->assertSame(self::OLD_HASH, $existing->password);
        $this->assertSame(1, User::query()->count());
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->run_([$this->user()], ['seoIndexing' => true]);
        $this->run_([$this->user()], ['seoIndexing' => true]);

        $this->assertSame(1, User::query()->count());
        $this->assertStringContainsString('1 waren al gelijk', Artisan::output());
    }

    public function test_a_trip_leader_is_linked_to_the_guide_profile_by_slug(): void
    {
        $guide = Guide::query()->create(['slug' => 'anna-de-vries', 'name' => 'Anna de Vries']);
        $this->run_([
            $this->user(['email' => 'anna@example.com', 'role' => 'reisleider', 'guideSlug' => 'anna-de-vries', 'twoFactor' => null]),
            $this->user(['email' => 'bram@example.com', 'role' => 'reisleider', 'guideSlug' => 'bestaat-niet', 'active' => false, 'twoFactor' => null]),
        ]);

        $this->assertSame($guide->id, User::query()->where('email', 'anna@example.com')->value('guide_id'));
        $bram = User::query()->where('email', 'bram@example.com')->sole();
        $this->assertNull($bram->guide_id);
        $this->assertTrue($bram->isBlocked(), 'an inactive user stays blocked');
        $this->assertFalse($bram->hasTwoFactor());
        $this->assertStringContainsString('1 reisleider(s) zonder reisleiderprofiel', Artisan::output());
    }

    public function test_a_normal_second_run_links_a_guide_profile_that_was_missing(): void
    {
        $leader = $this->user(['email' => 'anna@example.com', 'role' => 'reisleider', 'guideSlug' => 'anna-de-vries', 'twoFactor' => null]);
        $this->run_([$leader]);
        $this->assertStringContainsString('1 reisleider(s) zonder reisleiderprofiel', Artisan::output());
        $user = User::query()->where('email', 'anna@example.com')->sole();
        $user->forceFill(['name' => 'Eigen naam'])->save();
        $guide = Guide::query()->create(['slug' => 'anna-de-vries', 'name' => 'Anna de Vries']);

        $this->run_([$leader], [], ['--dry-run' => true]);
        $this->assertNull($user->refresh()->guide_id);
        $this->run_([$leader]);

        $this->assertSame($guide->id, $user->refresh()->guide_id);
        $this->assertSame('Eigen naam', $user->name);
    }

    public function test_overwrite_never_lifts_a_block_or_removes_two_factor_set_up_here(): void
    {
        $this->run_([$this->user()]);
        $user = User::query()->where('email', 'daniel@example.com')->sole();
        $user->forceFill(['blocked_at' => now(), 'two_factor_secret' => encrypt('NIEUWGEHEIM')])->save();

        $this->run_([$this->user(['name' => 'Oude naam', 'twoFactor' => null])], [], ['--overwrite' => true]);

        $user->refresh();
        $this->assertSame('Oude naam', $user->name);
        $this->assertTrue($user->isBlocked());
        $this->assertTrue($user->hasTwoFactor());
        $this->assertSame('NIEUWGEHEIM', decrypt((string) $user->two_factor_secret));
    }

    public function test_a_setting_chosen_here_stays_unless_overwrite_is_given(): void
    {
        $this->run_([], ['siteName' => 'Oude naam', 'seoIndexing' => true]);
        $key = NodeSettingKeys::localKey('siteName');
        $settings = app(SettingsService::class);
        $this->assertSame('Oude naam', $settings->get($key));
        $settings->restore($key, 'Nieuwe naam', true);
        // Back to the default leaves no row, only the audit entry of the administrator.
        $settings->restore('seo_indexing', false, true);
        app(AuditLog::class)->record('settings.updated', null, null, ['keys' => 'other,seo_indexing']);

        $this->run_([], ['siteName' => 'Oude naam', 'seoIndexing' => true]);

        $this->assertSame('Nieuwe naam', $settings->get($key));
        $this->assertFalse($settings->get('seo_indexing'));
        $this->assertStringContainsString('(blijft staan): siteName, seoIndexing', Artisan::output());
        $this->assertTrue(AuditEntry::query()->where('action', 'node_transfer.imported')->where('metadata->settings_kept_keys', 'siteName,seoIndexing')->exists());

        $this->run_([], ['siteName' => 'Oude naam'], ['--overwrite' => true]);
        $this->assertSame('Oude naam', $settings->get($key));
    }

    public function test_unusable_users_are_counted_and_skipped(): void
    {
        $this->run_([
            $this->user(['email' => 'geen-adres']),
            $this->user(['email' => 'rol@example.com', 'role' => 'onbekend']),
            $this->user(['email' => 'hash@example.com', 'passwordHash' => 'scrypt$1000$8$1$MDEy$AAAA']),
            $this->user(['email' => 'goed@example.com']),
        ]);

        $this->assertSame(['goed@example.com'], User::query()->pluck('email')->all());
        $this->assertStringContainsString('3 onbruikbaar', Artisan::output());
    }

    public function test_settings_are_taken_over_including_renamed_and_secret_ones(): void
    {
        $this->run_([], [
            'seoIndexing' => true,
            'mfaRequiredFor' => 'gegevens',
            'siteName' => 'Avanta Reizen',
            'hostTasksDone' => 'niet overnemen',
            'bestaatNiet' => 'x',
            'captchaMode' => 'bestaat-niet-als-keuze',
        ]);

        $settings = app(SettingsService::class);
        $this->assertTrue($settings->get('seo_indexing'));
        $this->assertSame('gegevens', $settings->get('two_factor_required_for'));
        $output = Artisan::output();
        $this->assertStringContainsString('bestaatNiet', $output);
        $this->assertStringNotContainsString('hostTasksDone', $output);
        $this->assertSame(0, DB::table('settings')->where('key', 'host_tasks_done')->count());
    }

    public function test_input_that_is_not_the_export_document_is_refused(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'transfer');
        $this->files[] = $file;
        file_put_contents($file, '{"version":2,"users":[],"settings":[]}');

        $this->assertSame(1, Artisan::call('avanta:import-node-accounts', ['--file' => $file]));
        $this->assertSame(1, Artisan::call('avanta:import-node-accounts', ['--file' => '/bestaat/niet']));
        file_put_contents($file, 'geen json');
        $this->assertSame(1, Artisan::call('avanta:import-node-accounts', ['--file' => $file]));
        $this->assertSame(0, User::query()->count());
    }
}
