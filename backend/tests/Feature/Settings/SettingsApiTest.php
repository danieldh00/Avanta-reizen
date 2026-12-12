<?php

namespace Tests\Feature\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Settings\Setting;
use App\Domains\Settings\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Beheer > Instellingen over the API: rights, reading a section, saving with validation and audit.
 */
class SettingsApiTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function administrator(): User
    {
        return User::factory()->role(Role::Administrator)->create();
    }

    public function test_settings_need_a_session_and_the_right_systeem(): void
    {
        $this->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen')->assertUnauthorized();
        $this->withHeaders(self::SPA_ORIGIN)->patchJson('/api/instellingen/organisatie/contact', ['values' => []])->assertUnauthorized();

        // Office has many rights, but not "systeem".
        $office = User::factory()->role(Role::Office)->create();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen/organisatie/contact')->assertForbidden();
        $this->actingAs($office)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/organisatie/contact', ['values' => ['org_city' => 'Goes']])->assertForbidden();
        $this->assertSame(0, Setting::query()->count());
    }

    public function test_the_groups_list_names_sections_without_values(): void
    {
        $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen')
            ->assertOk()
            ->assertJsonPath('groups.0.id', 'organisatie')
            ->assertJsonPath('groups.0.sections.0', ['id' => 'contact', 'label' => 'Contact en organisatie'])
            ->assertJsonMissingPath('groups.0.sections.0.fields');
    }

    public function test_a_section_shows_its_fields_with_the_defaults(): void
    {
        $response = $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)
            ->getJson('/api/instellingen/organisatie/contact')
            ->assertOk()
            ->assertJsonPath('section.label', 'Contact en organisatie')
            ->assertJsonPath('fields.0.key', 'contact_phone')
            ->assertJsonPath('fields.0.value', '0118 638427')
            ->assertJsonPath('fields.0.required', true)
            ->assertJsonPath('fields.0.max', 30);

        $field = $response->json('fields.1');
        $this->assertIsArray($field);
        $this->assertSame(['key', 'type', 'label', 'help', 'required', 'min', 'max', 'choices', 'value', 'is_set', 'confirm_on'], array_keys($field));
    }

    public function test_an_unknown_group_or_section_answers_404(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen/onbekend/contact')->assertNotFound();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen/organisatie/onbekend')->assertNotFound();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/instellingen/organisatie/onbekend', ['values' => []])->assertNotFound();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen/Organisatie/contact')->assertNotFound();
    }

    public function test_saving_normalises_stores_and_audits_only_the_changed_keys(): void
    {
        $admin = $this->administrator();

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->patchJson('/api/instellingen/organisatie/contact', ['values' => [
            'contact_email' => '  Kantoor@Example.com ',
            'org_city' => 'Goes',
            'contact_phone' => '0118 638427',
            'social_facebook' => 'https://www.facebook.com/avanta/',
        ]])
            ->assertOk()
            ->assertJsonPath('fields.1.value', 'kantoor@example.com')
            ->assertJsonPath('fields.4.value', 'Goes')
            ->assertJsonPath('fields.6.value', 'https://www.facebook.com/avanta');

        $this->assertSame('kantoor@example.com', app(SettingsService::class)->get('contact_email'));
        $this->assertSame($admin->id, Setting::query()->where('key', 'org_city')->sole()->updated_by);
        // The unchanged phone number (equal to the default) gets no row.
        $this->assertFalse(Setting::query()->where('key', 'contact_phone')->exists());

        $entry = AuditEntry::query()->where('action', 'settings.updated')->sole();
        $this->assertSame($admin->id, $entry->actor_id);
        $this->assertEquals(['group' => 'organisatie', 'section' => 'contact', 'keys' => 'contact_email,org_city,social_facebook'], $entry->metadata);
    }

    public function test_saving_the_default_again_removes_the_row_and_an_unchanged_value_writes_no_audit(): void
    {
        $admin = $this->administrator();
        $patch = fn (array $values) => $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/organisatie/ontwikkeling', ['values' => $values])->assertOk();

        $patch(['dev_banner_enabled' => false]);
        $this->assertFalse(app(SettingsService::class)->get('dev_banner_enabled'));
        $patch(['dev_banner_enabled' => false]);
        $patch(['dev_banner_enabled' => true]);

        $this->assertSame(0, Setting::query()->count());
        $this->assertSame(2, AuditEntry::query()->where('action', 'settings.updated')->count());
    }

    public function test_invalid_values_answer_422_with_the_message_of_the_field(): void
    {
        $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)->patchJson('/api/instellingen/organisatie/contact', ['values' => [
            'contact_phone' => 'bel me',
            'contact_email' => 'geen-adres',
            'org_kvk' => '1234',
            'social_youtube' => 'javascript:alert(1)',
            'org_city' => "Goes\nMiddelburg",
        ]])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'values.contact_phone' => ['Gebruik alleen cijfers, spaties, haakjes, een streepje en eventueel een + vooraan.'],
                'values.contact_email' => ['E-mailadres is geen geldig e-mailadres.'],
                'values.org_city' => ['Deze tekst bevat ongeldige tekens.'],
                'values.org_kvk' => ['Vul de acht cijfers van het KvK-nummer in.'],
                'values.social_youtube' => ['YouTube-kanaal is geen geldig webadres; begin met https://.'],
            ]);

        $this->assertSame(0, Setting::query()->count());
    }

    public function test_a_required_field_may_not_be_emptied_and_keys_of_other_sections_are_refused(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/organisatie/contact', ['values' => ['contact_email' => '']])
            ->assertUnprocessable()->assertJsonValidationErrors(['values.contact_email']);

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/organisatie/contact', ['values' => ['dev_banner_enabled' => false]])
            ->assertUnprocessable()->assertJsonValidationErrors(['values']);

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/organisatie/weblog', ['values' => ['blog_archive_url' => 'http://example.com']])
            ->assertUnprocessable()->assertJsonPath('errors', ['values.blog_archive_url' => ['Adres van het oude blogarchief is geen geldig webadres; begin met https://.']]);

        // A section without secrets has nothing to clear.
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/organisatie/weblog', ['clear' => ['blog_archive_url']])
            ->assertUnprocessable()->assertJsonValidationErrors(['clear.0']);

        $this->assertSame(0, Setting::query()->count());
    }

    public function test_settings_are_throttled(): void
    {
        $admin = $this->administrator();
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen')->assertOk();
        }
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)->getJson('/api/instellingen')->assertTooManyRequests();
    }
}
