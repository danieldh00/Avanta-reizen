<?php

namespace Tests\Feature\Seo;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Seo\SeoSettings;
use App\Domains\Settings\SettingsService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Instellingen > Vindbaarheid: defaults, the checks of the multi-line fields and the password asked when search engines
 * are let in.
 */
class SeoSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_ORIGIN = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private function administrator(): User
    {
        return User::factory()->role(Role::Administrator)->create();
    }

    public function test_the_group_has_the_defaults_of_the_current_app(): void
    {
        $settings = app(SettingsService::class);
        $this->assertFalse($settings->get(SeoSettings::INDEXING));
        $this->assertSame('https://www.avantareizen.nl', $settings->get(SeoSettings::SITE_URL));
        $this->assertTrue($settings->get('llms_enabled'));

        $this->actingAs($this->administrator())->withHeaders(self::SPA_ORIGIN)
            ->getJson('/api/instellingen/vindbaarheid/zoekmachines')
            ->assertOk()
            ->assertJsonPath('fields.0.key', SeoSettings::INDEXING)
            ->assertJsonPath('fields.0.confirm_on', true)
            ->assertJsonPath('fields.1.confirm_on', false);
    }

    public function test_robots_lines_and_sitemap_paths_are_checked_per_line(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/vindbaarheid/robots', ['values' => [
                'robots_extra' => "# eigen regels\nUser-agent: GPTBot\n\nDisallow: /intern/",
                'sitemap_exclude' => "/algemene-voorwaarden/\n/oud/*",
            ]])->assertOk();

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/vindbaarheid/robots', ['values' => [
                'robots_extra' => "User-agent: *\nCrawl-delay: 10",
                'sitemap_exclude' => "/goed/\nslecht pad",
            ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['values.robots_extra', 'values.sitemap_exclude']);

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/vindbaarheid/teksten', ['values' => ['default_description' => "Twee\nregels"]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['values.default_description' => 'Gebruik één regel.']);

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson('/api/instellingen/vindbaarheid/zoekmachines', ['values' => ['site_url' => 'https://www.avantareizen.nl/?a=1']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['values.site_url' => 'Gebruik een adres zonder ? of #.']);
    }

    public function test_letting_search_engines_in_asks_for_the_own_password(): void
    {
        $admin = $this->administrator();
        $url = '/api/instellingen/vindbaarheid/zoekmachines';

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson($url, ['values' => [SeoSettings::INDEXING => true]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password']);
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson($url, ['values' => [SeoSettings::INDEXING => true], 'password' => 'niet-mijn-wachtwoord'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['password' => 'Het huidige wachtwoord klopt niet.']);
        $this->assertFalse(app(SettingsService::class)->get(SeoSettings::INDEXING));

        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson($url, ['values' => [SeoSettings::INDEXING => true], 'password' => UserFactory::PASSWORD])
            ->assertOk()
            ->assertJsonPath('fields.0.value', true);

        // Already on, or switching off: no password needed.
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson($url, ['values' => [SeoSettings::INDEXING => true, 'google_verification' => 'abcDEF12_-']])->assertOk();
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson($url, ['values' => [SeoSettings::INDEXING => false]])
            ->assertOk()
            ->assertJsonPath('fields.0.value', false);
    }

    public function test_wrong_passwords_are_limited_to_five_per_ten_minutes(): void
    {
        $admin = $this->administrator();
        $url = '/api/instellingen/vindbaarheid/zoekmachines';
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
                ->patchJson($url, ['values' => [SeoSettings::INDEXING => true], 'password' => 'fout-'.$i])
                ->assertUnprocessable();
        }
        // Other field errors do not count, but now even the right password is refused for a while.
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson($url, ['values' => [SeoSettings::INDEXING => true], 'password' => UserFactory::PASSWORD])
            ->assertTooManyRequests();
        $this->assertFalse(app(SettingsService::class)->get(SeoSettings::INDEXING));
        // Saving something else in the section still works.
        $this->actingAs($admin)->withHeaders(self::SPA_ORIGIN)
            ->patchJson($url, ['values' => ['google_verification' => 'abcDEF12_-']])->assertOk();
    }
}
