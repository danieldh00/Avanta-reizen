<?php

namespace App\Domains\Mail;

use App\Domains\Settings\SettingsService;

/**
 * The values of the mail layout (Instellingen > E-mail > Mail-opmaak) for the mail views in resources/views/mail.
 * A colour that is too light for white text falls back to the default, so a mail always stays readable.
 */
final readonly class MailLayout
{
    /** File name of the embedded logo; the views refer to it as cid:<name>. */
    public const LOGO_NAME = 'avanta-logo.png';

    /** WCAG AA contrast for normal text against white. */
    private const MINIMUM_CONTRAST = 4.5;

    private const MAX_FOOTER_LINES = 6;

    public function __construct(private SettingsService $settings) {}

    public static function logoPath(): string
    {
        return resource_path('mail/'.self::LOGO_NAME);
    }

    public function organisationName(): string
    {
        $name = trim((string) $this->settings->get(MailSettings::FROM_NAME));

        return $name === '' ? 'Avanta Reizen' : $name;
    }

    public function headerColor(): string
    {
        $color = strtolower((string) $this->settings->get(MailSettings::HEADER_COLOR));
        if (preg_match('/^#[0-9a-f]{6}$/', $color) !== 1 || self::contrastWithWhite($color) < self::MINIMUM_CONTRAST) {
            return MailSettings::DEFAULT_HEADER_COLOR;
        }

        return $color;
    }

    /**
     * @return list<string>
     */
    public function footerLines(): array
    {
        $text = trim((string) $this->settings->get(MailSettings::FOOTER_TEXT));
        if ($text === '') {
            return [];
        }

        return array_slice(array_map(trim(...), explode("\n", $text)), 0, self::MAX_FOOTER_LINES);
    }

    /**
     * Contrast ratio between a #rrggbb colour and white (WCAG 2.1 relative luminance).
     */
    public static function contrastWithWhite(string $color): float
    {
        $channels = array_map(function (string $hex): float {
            $value = hexdec($hex) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($color, 1), 2));
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return 1.05 / ($luminance + 0.05);
    }
}
