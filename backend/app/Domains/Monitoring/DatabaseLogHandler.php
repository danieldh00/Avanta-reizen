<?php

namespace App\Domains\Monitoring;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Throwable;

/**
 * Log channel "app_log": warnings and errors in the table app_logs for Beheer > Logboek. Stores only the message
 * (e-mail addresses, phone numbers, dates, long numbers and tokens masked; a database error only as its SQLSTATE code,
 * because the driver message carries the bound values; at most 500 characters), the class of an exception and the
 * place in the code. Of the context only the keys in DETAILS, and only a value that is a code, a class or an id: other
 * context can hold personal data and is left out. Never fails: a log book that cannot be written (no
 * database, no table yet) must not break the request, and a database error while logging is not logged again.
 */
class DatabaseLogHandler extends AbstractProcessingHandler
{
    private const MAX_MESSAGE = 500;

    /** Context that tells which rule, record or check a message is about, with its Dutch label. */
    private const DETAILS = [
        'rule' => 'regel',
        'check' => 'controle',
        'reason' => 'reden',
        'soort' => 'soort',
        'error' => 'fout',
        'block' => 'blok',
        'booking_id' => 'aanmelding',
        'media_id' => 'foto',
        'person' => 'deelnemer',
        'recipient' => 'ontvanger',
        'user_id' => 'gebruiker',
        'line_id' => 'betaalregel',
        'line_cents' => 'centen op de site',
        'mollie_cents' => 'centen bij Mollie',
    ];

    private static bool $writing = false;

    public function __construct()
    {
        parent::__construct(Level::Warning);
    }

    protected function write(LogRecord $record): void
    {
        if (self::$writing) {
            return;
        }
        self::$writing = true;
        try {
            $exception = $record->context['exception'] ?? null;
            // In a savepoint: a failed insert must not abort a transaction the app is in.
            DB::transaction(fn () => DB::table('app_logs')->insert([
                'id' => (string) Str::uuid7(),
                'logged_at' => $record->datetime,
                'level' => strtolower($record->level->getName()),
                'message' => self::scrub($record->message).self::details($record->context),
                'exception' => $exception instanceof Throwable ? $exception::class : null,
                'location' => $exception instanceof Throwable ? self::location($exception) : null,
            ]));
        } catch (Throwable) {
            // The file log (channel single) still has the message.
        } finally {
            self::$writing = false;
        }
    }

    /**
     * Masks personal data and shortens the message: a database error becomes only its SQLSTATE code (the driver
     * message and the SQL carry the bound values, such as a name in "Key (name)=(...)"), then e-mail addresses,
     * long tokens, dates, phone numbers and long numbers are masked.
     */
    public static function scrub(string $message): string
    {
        if (preg_match('/SQLSTATE\[([0-9A-Z]{5})\]/', $message, $match) === 1) {
            return "Databasefout SQLSTATE[{$match[1]}]";
        }
        $message = preg_replace('/[^\s<>"\'(),;:]+@[^\s<>"\'(),;:]+/', '[adres]', $message) ?? '';
        $message = preg_replace('/\b[A-Za-z0-9_\-]{40,}\b/', '[token]', $message) ?? '';
        $message = preg_replace('/\b\d{1,4}[-\/.]\d{1,2}[-\/.]\d{1,4}\b/', '[datum]', $message) ?? '';
        $message = preg_replace('/(?:\+|\b)\d[\d \-]{7,}\d\b/', '[telefoon]', $message) ?? '';
        $message = preg_replace('/\b\d{6,}\b/', '[getal]', $message) ?? '';

        return mb_strimwidth($message, 0, self::MAX_MESSAGE, '…');
    }

    /**
     * The known context as " [regel: persons, fout: PDOException]", or nothing.
     *
     * @param  array<mixed>  $context
     */
    private static function details(array $context): string
    {
        $parts = [];
        foreach (self::DETAILS as $key => $label) {
            $value = $context[$key] ?? null;
            if ((is_string($value) || is_int($value)) && preg_match('/^[A-Za-z0-9_.:\\\\-]{1,120}$/', (string) $value) === 1) {
                $parts[] = $label.': '.(is_string($value) && str_contains($value, '\\') ? class_basename($value) : $value);
            }
        }

        return $parts === [] ? '' : ' ['.implode(', ', $parts).']';
    }

    /** File (relative to the application) and line of an exception. */
    private static function location(Throwable $exception): string
    {
        return Str::after($exception->getFile(), base_path().DIRECTORY_SEPARATOR).':'.$exception->getLine();
    }
}
