<?php

namespace App\Domains\Infobrief;

use App\Domains\Mail\MailFailure;
use App\Domains\Mail\MailHostRejected;
use App\Domains\Mail\MailServer;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;
use App\Support\Html\HtmlSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

/**
 * Starts, continues and finishes the mailing of an infobrief. Starting happens once, under a row lock: the recipients
 * are fixed at that moment (one row per booking and role) and one queue job per recipient is planned, spread over the
 * minutes at the pace of the setting `infobrief_per_minute`. A recipient is claimed by the job with one UPDATE
 * (wachtrij → bezig), so a job that runs twice, or a retry that overlaps, never sends twice.
 */
final class InfobriefSender
{
    /** A recipient that stays "bezig" longer than this many minutes is "onzeker": the worker stopped in the middle. */
    public const STALE_MINUTES = 15;

    /** Without a mail server the transport skips a mail without an error, so it must be checked before each mail. */
    public const NO_SERVER = 'Vul eerst de mailserver en het e-mailadres van de afzender in (Beheer > Instellingen > E-mail).';

    private const MONTHS = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];

    public function __construct(
        private readonly RecipientResolver $resolver,
        private readonly SettingsService $settings,
        private readonly TripDirectory $trips,
    ) {}

    /**
     * Fixes the recipients and plans the jobs. Returns false when the infobrief is not (any more) a draft; throws
     * InfobriefNotSendable when it cannot be sent as it is.
     *
     * @throws InfobriefNotSendable
     */
    public function start(string $infobriefId, string $actorId): bool
    {
        $this->requireServer();
        $queued = DB::transaction(function () use ($infobriefId, $actorId): ?array {
            $infobrief = Infobrief::query()->whereKey($infobriefId)->lockForUpdate()->first();
            if ($infobrief === null || $infobrief->status !== InfobriefStatus::Draft) {
                return null;
            }
            if (trim($infobrief->subject) === '') {
                throw new InfobriefNotSendable('Vul een onderwerp in.');
            }
            if (! HtmlSanitizer::hasText($infobrief->body_html)) {
                throw new InfobriefNotSendable('Schrijf eerst de tekst van de infobrief.');
            }
            $resolved = $this->resolver->resolve($infobrief);
            if ($resolved['too_many']) {
                throw new InfobriefNotSendable('Deze reis heeft meer dan '.RecipientResolver::MAX_BOOKINGS.' aanmeldingen; zo\'n mailing verstuurt het CRM niet in één keer.');
            }
            if (RecipientResolver::counts($resolved['list'])['total'] === 0) {
                throw new InfobriefNotSendable('Er is niemand om de infobrief naar te sturen.');
            }
            $now = CarbonImmutable::now();
            $ids = [];
            foreach ($resolved['list'] as $item) {
                $recipient = new InfobriefRecipient(['booking_id' => $item['booking_id'], 'role' => $item['role'],
                    'status' => $item['status'], 'note' => $item['note']]);
                $recipient->infobrief_id = $infobrief->id;
                $recipient->save();
                if ($item['status'] === RecipientStatus::Queued) {
                    $ids[] = $recipient->id;
                }
            }
            $infobrief->status = InfobriefStatus::Sending;
            $infobrief->sent_by = $actorId;
            $infobrief->send_started_at = $now;
            $infobrief->save();

            return $ids;
        });
        if ($queued === null) {
            return false;
        }
        $this->dispatch($infobriefId, $queued);

        return true;
    }

    /**
     * Plans the jobs of the given recipients, `infobrief_per_minute` per minute, after the commit.
     *
     * @param  list<string>  $recipientIds
     */
    public function dispatch(string $infobriefId, array $recipientIds): void
    {
        $perMinute = $this->perMinute();
        foreach ($recipientIds as $index => $recipientId) {
            SendInfobriefMail::dispatch($infobriefId, $recipientId)->delay(now()->addMinutes(intdiv($index, $perMinute)))->afterCommit();
        }
    }

    private function hasServer(): bool
    {
        return MailServer::fromSettings($this->settings)->isConfigured();
    }

    private function requireServer(): void
    {
        if (! $this->hasServer()) {
            throw new InfobriefNotSendable(self::NO_SERVER);
        }
    }

    private function perMinute(): int
    {
        return max(1, (int) $this->settings->get('infobrief_per_minute'));
    }

    /**
     * Sends the mail of one recipient. Claims the row first; whoever does not get the claim does nothing.
     */
    public function sendOne(string $infobriefId, string $recipientId): void
    {
        $claimed = InfobriefRecipient::query()->whereKey($recipientId)->where('infobrief_id', $infobriefId)
            ->where('status', RecipientStatus::Queued->value)
            ->update(['status' => RecipientStatus::Busy->value, 'updated_at' => now()]);
        if ($claimed !== 1) {
            return;
        }
        $recipient = InfobriefRecipient::query()->find($recipientId);
        $infobrief = Infobrief::query()->find($infobriefId);
        if ($recipient === null || $infobrief === null) {
            return;
        }
        $this->finish($recipient, $this->deliver($infobrief, $recipient));
        $this->finalize($infobriefId);
    }

    /**
     * A test mail of the draft to the address of the user, never to a recipient. Throws what the mailer throws.
     */
    public function sendTest(Infobrief $infobrief, string $to, string $callName): void
    {
        Notification::sendNow((new AnonymousNotifiable)->route('mail', $to), $this->notification($infobrief, RecipientRole::Participant, $callName, true));
    }

    /**
     * The mail as the recipient gets it, for the preview and the test mail.
     */
    public function notification(Infobrief $infobrief, RecipientRole $role, string $callName, bool $test = false): InfobriefNotification
    {
        $trip = $this->trips->summariesFor([$infobrief->trip_id])[$infobrief->trip_id] ?? null;
        $date = $trip === null ? null : CarbonImmutable::parse($trip['departure_date']);
        $departure = $date === null ? '' : $date->day.' '.self::MONTHS[$date->month - 1].' '.$date->year;

        return new InfobriefNotification(
            $infobrief->subject,
            MailHtml::prepare($infobrief->body_html, (string) $this->settings->get('site_url')),
            $trip['title'] ?? '',
            $departure,
            $role,
            $callName,
            $test,
        );
    }

    /**
     * Puts recipients that are "wachtrij" or "mislukt" back in the queue and plans their jobs again (retry of what
     * failed, or restart of jobs that got lost). A waiting row keeps its own job until the whole mailing should have been
     * done at the pace of the setting, plus the stale limit; only then its job counts as lost. "onzeker" is never sent
     * again on its own. Returns the number.
     *
     * @throws InfobriefNotSendable
     */
    public function retry(string $infobriefId): int
    {
        $this->requireServer();
        $ids = DB::transaction(function () use ($infobriefId): array {
            $infobrief = Infobrief::query()->whereKey($infobriefId)->lockForUpdate()->first();
            if ($infobrief === null || $infobrief->status === InfobriefStatus::Draft) {
                return [];
            }
            $failed = InfobriefRecipient::query()->where('infobrief_id', $infobriefId)->where('status', RecipientStatus::Failed->value)
                ->pluck('id')->all();
            InfobriefRecipient::query()->whereIn('id', $failed)
                ->update(['status' => RecipientStatus::Queued->value, 'note' => '', 'updated_at' => now()]);
            $infobrief->status = InfobriefStatus::Sending;
            $infobrief->send_finished_at = null;
            $infobrief->save();

            // Plan the jobs of what was just put back and of waiting rows that have been waiting so long that their job is
            // lost; the others still have their job, so a click during sending adds none and keeps the pace.
            $planned = InfobriefRecipient::query()->where('infobrief_id', $infobriefId)->where('status', '!=', RecipientStatus::Skipped->value)->count();
            $lostAfter = self::STALE_MINUTES + intdiv($planned, $this->perMinute());
            $ids = InfobriefRecipient::query()->where('infobrief_id', $infobriefId)->where('status', RecipientStatus::Queued->value)
                ->where(fn ($query) => $query->whereIn('id', $failed)->orWhere('updated_at', '<', now()->subMinutes($lostAfter)))
                ->orderBy('created_at')->orderBy('id')->pluck('id')->all();
            // Counted from this new plan, so a second click does not plan them again.
            InfobriefRecipient::query()->whereIn('id', $ids)->update(['updated_at' => now()]);

            return $ids;
        });
        if ($ids === []) {
            $this->finalize($infobriefId);

            return 0;
        }
        /** @var list<string> $ids */
        $this->dispatch($infobriefId, $ids);

        return count($ids);
    }

    /**
     * Turns recipients that were "bezig" for too long into "onzeker", then closes infobrieven that have nothing left.
     * Returns the number of recipients changed.
     */
    public function sweep(): int
    {
        $count = InfobriefRecipient::query()->where('status', RecipientStatus::Busy->value)
            ->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => RecipientStatus::Uncertain->value, 'note' => 'De mail werd verstuurd toen de verwerking stopte; controleer of hij is aangekomen.', 'updated_at' => now()]);
        foreach (Infobrief::query()->where('status', InfobriefStatus::Sending->value)->pluck('id')->all() as $id) {
            if (is_string($id)) {
                $this->finalize($id);
            }
        }

        return $count;
    }

    /**
     * Marks the infobrief as sent when no recipient is waiting or busy any more.
     */
    public function finalize(string $infobriefId): void
    {
        DB::transaction(function () use ($infobriefId): void {
            $infobrief = Infobrief::query()->whereKey($infobriefId)->lockForUpdate()->first();
            if ($infobrief === null || $infobrief->status !== InfobriefStatus::Sending) {
                return;
            }
            $open = InfobriefRecipient::query()->where('infobrief_id', $infobriefId)
                ->whereIn('status', [RecipientStatus::Queued->value, RecipientStatus::Busy->value])->exists();
            if (! $open) {
                $infobrief->status = InfobriefStatus::Sent;
                $infobrief->send_finished_at = CarbonImmutable::now();
                $infobrief->save();
            }
        });
    }

    /**
     * @return array{status: RecipientStatus, note: string}
     */
    private function deliver(Infobrief $infobrief, InfobriefRecipient $recipient): array
    {
        if ($recipient->booking_id !== null && $this->resolver->isCancelled($recipient->booking_id)) {
            $this->passOn($recipient);

            return ['status' => RecipientStatus::Skipped, 'note' => 'aanmelding geannuleerd'];
        }
        $address = $recipient->booking_id === null ? null : $this->resolver->addressFor($recipient->booking_id, $recipient->role);
        if ($address === null) {
            return ['status' => RecipientStatus::Skipped, 'note' => 'geen bruikbaar e-mailadres meer'];
        }
        if (! $this->hasServer()) {
            // The setting was emptied while the mailing runs: failed, so "Opnieuw" sends it after all.
            return ['status' => RecipientStatus::Failed, 'note' => self::NO_SERVER];
        }
        try {
            Notification::sendNow((new AnonymousNotifiable)->route('mail', $address['email']),
                $this->notification($infobrief, $recipient->role, $address['call_name']));
        } catch (\Throwable $error) {
            // Only the class in the log: the message of a mailer can hold the address.
            logger()->warning('Infobrief mail failed.', ['recipient' => $recipient->id, 'error' => $error::class]);

            return ['status' => RecipientStatus::Failed, 'note' => $error instanceof TransportExceptionInterface
                || $error instanceof MailHostRejected ? Str::limit(MailFailure::advice($error), 290, '') : 'De mail kon niet worden verstuurd.'];
        }

        return ['status' => RecipientStatus::Sent, 'note' => ''];
    }

    /**
     * One address gets one mail, planned for the first recipient with it. When that booking is cancelled, the mail goes
     * to the next recipient with the same address (another child of the same parent), who was skipped for that reason.
     */
    private function passOn(InfobriefRecipient $cancelled): void
    {
        $address = $cancelled->booking_id === null ? null : $this->resolver->addressFor($cancelled->booking_id, $cancelled->role);
        if ($address === null) {
            return;
        }
        $next = $this->resolver->firstWithAddress(
            InfobriefRecipient::query()->where('infobrief_id', $cancelled->infobrief_id)
                ->where('status', RecipientStatus::Skipped->value)->where('note', RecipientResolver::SAME_ADDRESS)
                ->orderBy('created_at')->orderBy('id')->get(),
            $address['email'],
        );
        if ($next === null) {
            return;
        }
        $next->status = RecipientStatus::Queued;
        $next->note = '';
        $next->save();
        $this->dispatch($cancelled->infobrief_id, [$next->id]);
    }

    /**
     * @param  array{status: RecipientStatus, note: string}  $result
     */
    private function finish(InfobriefRecipient $recipient, array $result): void
    {
        $recipient->status = $result['status'];
        $recipient->note = $result['note'];
        $recipient->sent_at = $result['status'] === RecipientStatus::Sent ? CarbonImmutable::now() : null;
        $recipient->save();
    }
}
