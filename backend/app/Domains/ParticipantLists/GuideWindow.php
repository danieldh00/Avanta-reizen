<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * The window in which a trip leader may export identity and health data of their participants: from `before` days
 * before the departure to `after` days after the return (departure + duration - 1; without a duration the departure
 * day itself). Set in Beheer > Instellingen > Reisleider. "Today" is the date in Europe/Amsterdam.
 */
final readonly class GuideWindow
{
    public function __construct(public int $before, public int $after) {}

    public static function fromSettings(SettingsService $settings): self
    {
        return new self(
            self::days($settings->get(ParticipantListSettings::DAYS_BEFORE), 14),
            self::days($settings->get(ParticipantListSettings::DAYS_AFTER), 0),
        );
    }

    /** Whether today lies in the window of a trip; a trip without a departure date never does. */
    public function contains(string $departureDate, ?int $durationDays, ?CarbonImmutable $now = null): bool
    {
        $today = ($now ?? CarbonImmutable::now('Europe/Amsterdam'))->setTimezone('Europe/Amsterdam')->startOfDay();
        $departure = CarbonImmutable::parse($departureDate, 'Europe/Amsterdam')->startOfDay();
        $return = $departure->addDays(max($durationDays ?? 1, 1) - 1);

        return $today->greaterThanOrEqualTo($departure->subDays($this->before))
            && $today->lessThanOrEqualTo($return->addDays($this->after));
    }

    /** Dutch description for the screen. */
    public function describe(): string
    {
        $before = $this->before === 1 ? '1 dag' : $this->before.' dagen';
        $after = match ($this->after) {
            0 => 'tot en met de terugkomstdag',
            1 => 'tot 1 dag na terugkomst',
            default => 'tot '.$this->after.' dagen na terugkomst',
        };

        return 'vanaf '.$before.' vóór vertrek '.$after;
    }

    private static function days(mixed $value, int $fallback): int
    {
        return is_int($value) && $value >= 0 ? min($value, ParticipantListSettings::MAX_DAYS) : $fallback;
    }
}
