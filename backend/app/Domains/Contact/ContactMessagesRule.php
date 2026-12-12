<?php

namespace App\Domains\Contact;

use App\Domains\Retention\RetentionRule;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * Messages from the contact form older than the term in Instellingen > Bewaartermijnen (`retention_contact_months`,
 * 12 months by default). The whole message goes, with its note: nothing of it is needed for the books. The term counts
 * from the day the message arrived, also when it is still new. The nightly round pauses with the switch in the
 * settings, like the other rules with a term from the settings.
 */
final class ContactMessagesRule implements RetentionRule
{
    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'contact_messages';
    }

    public function label(): string
    {
        return 'Berichten via het contactformulier na de bewaartermijn';
    }

    public function count(CarbonImmutable $now): int
    {
        return ContactMessage::query()->where('created_at', '<', $this->limit($now))->count();
    }

    public function purge(CarbonImmutable $now): int
    {
        return ContactMessage::query()->toBase()->where('created_at', '<', $this->limit($now))->delete();
    }

    public function alwaysRuns(): bool
    {
        return false;
    }

    private function limit(CarbonImmutable $now): CarbonImmutable
    {
        return $now->subMonths(max(1, (int) $this->settings->get('retention_contact_months')));
    }
}
