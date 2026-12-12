<?php

namespace App\Domains\Infobrief;

/**
 * Prepares the formatted text of an infobrief for a mail client: relative links and images become absolute (a mail
 * has no site to be relative to) and images get a maximum width. The text itself was cleaned by HtmlSanitizer when it
 * was saved; this only adds attributes and addresses.
 */
final class MailHtml
{
    public static function prepare(string $html, string $siteUrl): string
    {
        $base = rtrim($siteUrl, '/');
        $absolute = preg_replace_callback('/\b(href|src)="(\/[^"]*)"/', fn (array $match): string => $match[1].'="'.$base.$match[2].'"', $html) ?? '';

        return preg_replace('/<img\b/', '<img style="max-width:100%;height:auto"', $absolute) ?? '';
    }
}
