<?php

namespace App\Domains\PublicSite;

use App\Domains\Captcha\CaptchaVerifier;
use App\Domains\Settings\SettingsService;

/**
 * The settings the public site needs for every page (/api/public/site): what Beheer holds about the name, the
 * address, search engines, contact, the "in development" bar and the site key of the captcha. A fixed list of keys:
 * never a secret, never an internal setting.
 */
final class PublicSiteInfo
{
    /** Keys that are plain text or numbers, as they come out of the settings layer. */
    private const TEXT_KEYS = [
        'site_url', 'site_name', 'home_title', 'default_description', 'social_image', 'google_verification',
        'bing_verification', 'robots_extra', 'sitemap_exclude', 'llms_intro', 'contact_phone', 'contact_email',
        'org_street', 'org_postal_code', 'org_city', 'org_kvk', 'social_facebook', 'social_instagram',
        'social_youtube', 'social_linkedin', 'blog_archive_label', 'blog_archive_url', 'dev_banner_text',
        'analytics_measurement_id', 'clarity_project_id',
    ];

    private const FLAG_KEYS = ['seo_indexing', 'llms_enabled', 'dev_banner_enabled', 'analytics_enabled'];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly CaptchaVerifier $captcha,
    ) {}

    /**
     * @return array<string, string|bool>
     */
    public function settings(): array
    {
        $values = [];
        foreach (self::TEXT_KEYS as $key) {
            $values[$key] = (string) $this->settings->get($key);
        }
        foreach (self::FLAG_KEYS as $key) {
            $values[$key] = $this->settings->get($key) === true;
        }
        // The key of the browser side of the captcha (public by design); empty when the captcha is not in use, and the
        // forms of the site then load nothing of Google. The secret never leaves the server.
        $values['captcha_site_key'] = $this->captcha->siteKey();

        return $values;
    }
}
