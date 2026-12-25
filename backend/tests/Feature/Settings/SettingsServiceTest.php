<?php

namespace Tests\Feature\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Settings\Setting;
use App\Domains\Settings\SettingField;
use App\Domains\Settings\SettingGroup;
use App\Domains\Settings\SettingSection;
use App\Domains\Settings\SettingsRegistry;
use App\Domains\Settings\SettingsService;
use App\Domains\Settings\SettingType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

/**
 * The settings service with every type: secrets stay encrypted and hidden, stale values fall back to the default and
 * a key exists only once.
 */
class SettingsServiceTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    protected function setUp(): void
    {
        parent::setUp();

        app(SettingsRegistry::class)->add(new SettingGroup('proef', 'Proef', 99, [
            new SettingSection('alles', 'Alle soorten', 'Een veld van elk type.', [
                new SettingField('test_secret', SettingType::Secret, 'Sleutel', min: 8, max: 100),
                new SettingField('test_count', SettingType::Integer, 'Aantal', 15, min: 1, max: 50),
                new SettingField('test_mode', SettingType::Choice, 'Stand', 'uit', choices: ['uit' => 'Uit', 'aan' => 'Aan']),
                new SettingField('test_note', SettingType::Textarea, 'Notitie'),
            ]),
        ]));
    }

    /**
     * @param  array<string, mixed>  $values
     * @return TestResponse<JsonResponse>
     */
    private function save(array $values): TestResponse
    {
        return $this->actingAs(User::factory()->role(Role::Administrator)->create())->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/proef/alles', ['values' => $values]);
    }

    public function test_a_secret_is_stored_encrypted_never_shown_and_kept_when_left_empty(): void
    {
        $this->save(['test_secret' => 'geheim-1234'])
            ->assertOk()
            ->assertJsonPath('fields.0.value', null)
            ->assertJsonPath('fields.0.is_set', true);

        $raw = DB::table('settings')->where('key', 'test_secret')->value('value');
        $this->assertIsString($raw);
        $this->assertStringNotContainsString('geheim-1234', $raw);
        $this->assertSame('geheim-1234', app(SettingsService::class)->get('test_secret'));

        $this->save(['test_secret' => ''])->assertOk()->assertJsonPath('fields.0.is_set', true);
        $this->assertSame('geheim-1234', app(SettingsService::class)->get('test_secret'));

        $this->save(['test_secret' => 'kort'])->assertUnprocessable()->assertJsonValidationErrors(['values.test_secret']);
    }

    public function test_a_secret_can_be_cleared_explicitly_and_that_is_audited(): void
    {
        $this->save(['test_secret' => 'geheim-1234'])->assertOk();

        $this->actingAs(User::factory()->role(Role::Administrator)->create())->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/proef/alles', ['clear' => ['test_secret']])
            ->assertOk()
            ->assertJsonPath('fields.0.is_set', false);

        $this->assertFalse(Setting::query()->where('key', 'test_secret')->exists());
        $this->assertSame('', app(SettingsService::class)->get('test_secret'));
        $this->assertEquals(
            ['group' => 'proef', 'section' => 'alles', 'keys' => 'test_secret'],
            AuditEntry::query()->where('action', 'settings.updated')->latest('occurred_at')->firstOrFail()->metadata,
        );

        // Setting and clearing the same secret at once is refused.
        $this->actingAs(User::factory()->role(Role::Administrator)->create())->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/proef/alles', ['values' => ['test_secret' => 'nieuw-geheim'], 'clear' => ['test_secret']])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['clear.0' => ['Vul een nieuwe waarde in of wis het geheim, niet allebei.']]);
        $this->assertFalse(Setting::query()->where('key', 'test_secret')->exists());

        // Only secrets can be cleared.
        $this->actingAs(User::factory()->role(Role::Administrator)->create())->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/proef/alles', ['clear' => ['test_count']])
            ->assertUnprocessable()->assertJsonValidationErrors(['clear.0']);
    }

    public function test_an_unset_secret_reports_not_set_and_an_unreadable_one_reads_as_empty(): void
    {
        $this->save(['test_count' => 20])->assertOk()->assertJsonPath('fields.0.is_set', false);

        Setting::query()->create(['key' => 'test_secret', 'value' => 'niet-versleuteld']);
        $this->assertSame('', app(SettingsService::class)->get('test_secret'));
        // A secret that cannot be decrypted (other APP_KEY) does not count as set.
        $this->save(['test_count' => 21])->assertOk()->assertJsonPath('fields.0.is_set', false);
    }

    public function test_integers_and_choices_are_validated_and_stored_in_their_type(): void
    {
        $this->save(['test_count' => 51, 'test_mode' => 'misschien'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'values.test_count' => ['Aantal moet tussen 1 en 50 liggen.'],
                'values.test_mode' => ['Stand: kies een van de mogelijkheden.'],
            ]);

        $this->save(['test_count' => '20', 'test_mode' => 'aan', 'test_note' => "Regel een\r\nRegel twee "])
            ->assertOk()
            ->assertJsonPath('fields.1.value', 20)
            ->assertJsonPath('fields.2.value', 'aan')
            ->assertJsonPath('fields.2.choices', [['value' => 'uit', 'label' => 'Uit'], ['value' => 'aan', 'label' => 'Aan']])
            ->assertJsonPath('fields.3.value', "Regel een\nRegel twee");

        $this->assertSame(20, app(SettingsService::class)->get('test_count'));
    }

    public function test_a_stored_value_that_no_longer_fits_gives_the_default(): void
    {
        Setting::query()->create(['key' => 'test_count', 'value' => 500]);
        Setting::query()->create(['key' => 'test_mode', 'value' => 'verdwenen']);
        Setting::query()->create(['key' => 'dev_banner_enabled', 'value' => 'ja']);
        Setting::query()->create(['key' => 'org_city', 'value' => 12]);

        $settings = app(SettingsService::class);
        $this->assertSame(15, $settings->get('test_count'));
        $this->assertSame('uit', $settings->get('test_mode'));
        $this->assertTrue($settings->get('dev_banner_enabled'));
        $this->assertSame('', $settings->get('org_city'));
    }

    public function test_an_unknown_key_is_a_programming_error(): void
    {
        $this->expectException(InvalidArgumentException::class);
        app(SettingsService::class)->get('bestaat_niet');
    }

    public function test_a_key_outside_the_section_is_refused_by_the_service(): void
    {
        $registry = app(SettingsRegistry::class);
        $group = $registry->group('organisatie');
        $section = $group?->section('weblog');
        $this->assertNotNull($group);
        $this->assertNotNull($section);

        $this->expectException(InvalidArgumentException::class);
        app(SettingsService::class)->update($group, $section, ['org_city' => 'Goes'], null);
    }

    public function test_a_key_or_group_can_only_be_registered_once(): void
    {
        $registry = app(SettingsRegistry::class);
        $field = new SettingField('org_city', SettingType::Text, 'Plaats');

        try {
            $registry->add(new SettingGroup('dubbel', 'Dubbel', 1, [new SettingSection('a', 'A', '', [$field])]));
            $this->fail('A duplicate key must be refused.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('org_city', $exception->getMessage());
        }

        $this->expectException(LogicException::class);
        $registry->add(new SettingGroup('organisatie', 'Nog eens', 1, []));
    }

    public function test_groups_are_listed_in_menu_order(): void
    {
        $ids = array_map(fn (SettingGroup $group): string => $group->id, app(SettingsRegistry::class)->groups());

        $this->assertSame(['organisatie', 'toegang', 'bewaartermijnen', 'reizen', 'betalingen', 'reisleider', 'vindbaarheid', 'e-mail', 'systeem', 'proef'], $ids);
    }

    public function test_a_slow_reader_does_not_put_an_old_value_back(): void
    {
        // The state a reader leaves that read version and values just before a change was committed.
        $service = fn (): SettingsService => $this->app->make(SettingsService::class);
        $this->save(['test_count' => 20])->assertOk();
        $this->app->forgetInstance(SettingsService::class);
        $this->assertSame(20, $service()->get('test_count'));
        $old = Cache::get('settings.values');

        $this->save(['test_count' => 30])->assertOk();
        Cache::forever('settings.values', $old);

        $this->app->forgetInstance(SettingsService::class);
        $this->assertSame(30, $service()->get('test_count'));
    }

    public function test_a_change_inside_a_transaction_counts_at_once_and_a_rollback_undoes_it(): void
    {
        $registry = app(SettingsRegistry::class);
        $group = $registry->group('proef');
        $section = $group?->section('alles');
        $this->assertNotNull($group);
        $this->assertNotNull($section);
        $settings = app(SettingsService::class);
        $this->assertSame(15, $settings->get('test_count'));

        DB::beginTransaction();
        $settings->update($group, $section, ['test_count' => 40], null);
        $this->assertSame(40, $settings->get('test_count'));
        DB::rollBack();

        $this->assertSame(15, $settings->get('test_count'));
    }
}
