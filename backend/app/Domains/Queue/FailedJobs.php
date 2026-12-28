<?php

namespace App\Domains\Queue;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * The queue as Beheer > Wachtrij shows it: how many jobs wait, and the failed jobs with a readable name and a short
 * error. A failed job can be tried again or removed. Payloads never leave the server: they can hold addresses and the
 * content of a mail.
 */
class FailedJobs
{
    /** The list shows at most this many failed jobs, newest first. */
    public const LIMIT = 200;

    /** Labels for known jobs; an unknown job shows its class name. */
    public const LABELS = [
        'App\Domains\Account\ResetPasswordNotification' => 'Mail: wachtwoord herstellen',
        'App\Domains\Account\PasswordChangedNotification' => 'Mail: wachtwoord gewijzigd',
        'App\Domains\Users\EmailChangedNotification' => 'Mail: e-mailadres gewijzigd',
        'App\Domains\Users\InviteNotification' => 'Mail: uitnodiging',
        'App\Domains\Identity\TwoFactorChangedNotification' => 'Mail: tweestapsverificatie gewijzigd',
        'App\Domains\Bookings\BookingConfirmationNotification' => 'Mail: bevestiging van een aanmelding',
        'App\Domains\Bookings\BookingReceivedNotification' => 'Mail aan kantoor: nieuwe aanmelding',
        'App\Domains\Bookings\GuardianConfirmationNotification' => 'Mail: bevestiging aan ouder of voogd',
        'App\Domains\Contact\ContactMessageNotification' => 'Mail aan kantoor: contactbericht',
        'App\Domains\Payments\PaidAfterCancellingNotification' => 'Mail: betaald na annuleren',
        'App\Domains\Payments\PaymentReminderNotification' => 'Mail: betaalherinnering',
        'App\Domains\Infobrief\InfobriefNotification' => 'Mail: infobrief',
        'App\Domains\Infobrief\SendInfobriefMail' => 'Infobrief versturen',
        'App\Domains\Traveller\TravellerNotification' => 'Mail: reizigersaccount',
        'App\Domains\Monitoring\MonitorAlertNotification' => 'Mail: melding van de bewaking',
        'App\Domains\Media\ProcessUploadJob' => 'Foto verwerken',
    ];

    /**
     * @return array{waiting: int, failed: int}
     */
    public function counts(): array
    {
        return [
            'waiting' => DB::table('jobs')->count(),
            'failed' => DB::table('failed_jobs')->count(),
        ];
    }

    /**
     * @return list<array{id: string, job: string, queue: string, failed_at: string, error: string}>
     */
    public function list(): array
    {
        return array_values(DB::table('failed_jobs')
            ->select(['uuid', 'queue', 'payload', 'exception', 'failed_at'])
            ->orderByDesc('failed_at')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn (object $row): array => [
                'id' => self::text($row, 'uuid'),
                'job' => self::label(self::text($row, 'payload')),
                'queue' => self::text($row, 'queue'),
                'failed_at' => CarbonImmutable::parse(self::text($row, 'failed_at'))->toIso8601String(),
                'error' => self::summary(self::text($row, 'exception')),
            ])
            ->all());
    }

    public function exists(string $id): bool
    {
        return DB::table('failed_jobs')->where('uuid', $id)->exists();
    }

    /** Puts a failed job back on the queue (Laravel's queue:retry). */
    public function retry(string $id): void
    {
        Artisan::call('queue:retry', ['id' => [$id]]);
    }

    public function forget(string $id): void
    {
        DB::table('failed_jobs')->where('uuid', $id)->delete();
    }

    private static function text(object $row, string $column): string
    {
        $value = get_object_vars($row)[$column] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    private static function label(string $payload): string
    {
        $decoded = json_decode($payload, true);
        $name = is_array($decoded) && is_string($decoded['displayName'] ?? null) ? $decoded['displayName'] : '';

        return self::LABELS[$name] ?? ($name === '' ? 'Onbekende taak' : class_basename($name));
    }

    /**
     * First line of the exception, without e-mail addresses and at most 300 characters.
     */
    private static function summary(string $exception): string
    {
        $line = strtok($exception, "\n");
        $line = preg_replace('/[^\s<>"\']+@[^\s<>"\']+/', '[adres]', $line === false ? '' : $line) ?? '';

        return mb_strimwidth(trim($line), 0, 300, '…');
    }
}
