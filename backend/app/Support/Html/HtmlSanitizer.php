<?php

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerAction;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Cleans formatted text (FAQ answers, and later pages, blog and the body of guides, travel types and trips) with an
 * allowlist: only formatting tags and safe attributes stay. Unknown tags disappear but keep their text; scripts,
 * styles, forms and embedded content disappear with their content. Links may only point to http(s), mailto, tel or a
 * relative address, images only to http(s) or a relative address. Every save goes through clean(); the editor in the
 * SPA is never trusted.
 */
final class HtmlSanitizer
{
    /** Tags that stay, with their allowed attributes. */
    private const ALLOWED = [
        'p' => [], 'br' => [], 'hr' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [],
        'ul' => [], 'ol' => [], 'li' => [], 'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [],
        'sup' => [], 'sub' => [], 'blockquote' => [], 'figure' => [], 'figcaption' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
        'a' => ['href', 'title'], 'img' => ['src', 'alt', 'width', 'height'],
    ];

    /** Tags that disappear together with their content. */
    private const DROPPED = ['script', 'style', 'noscript', 'form', 'input', 'button', 'select', 'textarea', 'option',
        'object', 'embed', 'iframe', 'svg', 'math', 'link', 'meta', 'template', 'head', 'title'];

    /**
     * Longest input in bytes; a longer input would be cut. The form request of each field sets its own, smaller limit
     * with the rule RichText, which also checks these bytes.
     */
    public const MAX_INPUT = 200_000;

    private SymfonySanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->defaultAction(HtmlSanitizerAction::Block)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            ->withMaxInputLength(self::MAX_INPUT);
        foreach (self::ALLOWED as $element => $attributes) {
            $config = $config->allowElement($element, $attributes);
        }
        foreach (self::DROPPED as $element) {
            $config = $config->dropElement($element);
        }
        $this->sanitizer = new SymfonySanitizer($config);
    }

    /**
     * The safe HTML of a fragment: allowlisted tags only, h1 as h2 and h6 as h5; empty paragraphs, links
     * without an address and images without a source removed; surrounding whitespace trimmed.
     */
    public function clean(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }
        // Raw-text elements first, so their content never shows up as text, whichever parser runs.
        $html = preg_replace('#<(script|style|noscript|template|textarea|title)\b[^>]*>.*?</\1\s*>#is', '', $html) ?? '';
        $renamed = preg_replace(['/<(\/?)h1\b/i', '/<(\/?)h6\b/i'], ['<$1h2', '<$1h5'], $html) ?? '';
        $clean = $this->sanitizer->sanitize($renamed);
        $clean = preg_replace('#<a>(.*?)</a>#s', '$1', $clean) ?? '';
        $clean = preg_replace('#<img(?![^>]*\ssrc=)[^>]*>#', '', $clean) ?? '';
        $clean = preg_replace('#<p>(?:\s|&nbsp;|&\#160;|\x{00A0}|<br ?/?>)*</p>#u', '', $clean) ?? '';
        foreach (['width', 'height', 'colspan', 'rowspan'] as $numeric) {
            $clean = preg_replace('/ '.$numeric.'="(?!\d{1,4}")[^"]*"/', '', $clean) ?? '';
        }

        return trim($clean);
    }

    /**
     * Whether a cleaned fragment holds visible text (an answer of only empty tags counts as empty).
     */
    public static function hasText(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5), " \t\n\r\0\x0B\u{00A0}") !== '';
    }
}
