<?php

namespace App\Domains\Mail;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Small helpers for mails with form data (bookings, contact): rows as "Label: value" lines, amounts in euros and dates
 * in Dutch. Text from the visitor is escaped for Markdown (the mail layout renders lines as Markdown), so a name can
 * never become a link or a heading in a mail.
 */
final class MailText
{
    private const MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september',
        'oktober', 'november', 'december'];

    /**
     * Adds one line per row with a value; empty values are left out.
     *
     * @param  list<array{0: string, 1: string}>  $rows
     */
    public static function rows(MailMessage $mail, array $rows): MailMessage
    {
        foreach ($rows as [$label, $value]) {
            if (trim($value) !== '') {
                $mail->line($label.': '.self::plain($value));
            }
        }

        return $mail;
    }

    /** Visitor text with every Markdown character escaped and line breaks flattened. */
    public static function plain(string $text): string
    {
        return self::escape(self::subject($text));
    }

    /**
     * Text for a subject line, which is not Markdown: line breaks and control characters become spaces, the rest stays
     * as the visitor wrote it.
     */
    public static function subject(string $text): string
    {
        return trim((string) preg_replace('/[\s\p{Cc}]+/u', ' ', $text));
    }

    /**
     * Escapes what Markdown would read as formatting: the characters anywhere, and at the start of a line also what makes
     * a heading, list or rule. `<` and `>` are left to the view, which encodes them.
     */
    public static function escape(string $text): string
    {
        $escaped = (string) preg_replace('/([\\\\`*_\[\]!|])/', '\\\\$1', $text);

        return (string) preg_replace(['/^([ \t]*)([#+=~-])/m', '/^([ \t]*\d+)([.)])/m'], '$1\\\\$2', $escaped);
    }

    /** The Markdown lines of a mail as plain text, for the text version: without heading and bold marks and escapes. */
    public static function unescape(string $markdown): string
    {
        return (string) preg_replace(['/^# /m', '/(?<!\\\\)\*\*/', '/\\\\([\\\\`*_\[\]!|#+=~.)-])/'], ['', '', '$1'], $markdown);
    }

    /** An amount in cents as "€ 1.295,00". */
    public static function euro(int $cents): string
    {
        return '€ '.number_format($cents / 100, 2, ',', '.');
    }

    /** A date (yyyy-mm-dd) as "1 juli 2027". */
    public static function date(string $date): string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1 || ! isset(self::MONTHS[(int) $parts[2] - 1])) {
            return $date;
        }

        return (int) $parts[3].' '.self::MONTHS[(int) $parts[2] - 1].' '.$parts[1];
    }

    /** Dutch label of the payment choice. */
    public static function payment(string $choice): string
    {
        return $choice === 'totaal' ? 'In één keer het totaal' : 'Eerst de aanbetaling';
    }
}
