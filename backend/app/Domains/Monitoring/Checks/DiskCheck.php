<?php

namespace App\Domains\Monitoring\Checks;

use App\Domains\Monitoring\CheckResult;
use App\Domains\Monitoring\MonitorCheck;
use App\Domains\Monitoring\MonitoringSettings;
use App\Domains\Settings\SettingsService;

/**
 * Free space on the disk of the storage folder (photos, logs): below the minimum an error, below twice the minimum a
 * warning.
 */
class DiskCheck implements MonitorCheck
{
    public function __construct(private readonly SettingsService $settings) {}

    public function key(): string
    {
        return 'schijf';
    }

    public function label(): string
    {
        return 'Schijfruimte';
    }

    public function run(): CheckResult
    {
        [$free, $total] = $this->space();
        if ($free === null || $total === null || $total <= 0) {
            return CheckResult::off('De schijfruimte is niet te lezen.');
        }
        $percent = (int) floor($free / $total * 100);
        $minimum = (int) $this->settings->get(MonitoringSettings::DISK_MIN_PERCENT);
        $text = "{$percent}% vrij (".self::gigabytes($free).' van '.self::gigabytes($total).').';
        if ($percent < $minimum) {
            return CheckResult::error("Bijna vol: {$text}");
        }
        if ($percent < 2 * $minimum) {
            return CheckResult::warn("Weinig ruimte: {$text}");
        }

        return CheckResult::ok($text);
    }

    /**
     * @return array{0: float|null, 1: float|null} free and total bytes
     */
    protected function space(): array
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return [$free === false ? null : $free, $total === false ? null : $total];
    }

    private static function gigabytes(float $bytes): string
    {
        return number_format($bytes / 1024 ** 3, 1, ',', '.').' GB';
    }
}
