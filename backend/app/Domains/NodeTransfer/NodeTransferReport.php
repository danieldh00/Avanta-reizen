<?php

namespace App\Domains\NodeTransfer;

/**
 * The counts of a move: what happened (or, in a dry run, would happen). Holds counts and setting keys only, never a
 * value, so it is safe to print and to put in the audit log.
 */
final class NodeTransferReport
{
    public int $created = 0;

    public int $updated = 0;

    /** Users that already exist here and were left alone (no --overwrite). */
    public int $existing = 0;

    /** Users whose data cannot be used (no valid address, unknown role, unreadable password hash). */
    public int $rejected = 0;

    public int $withTwoFactor = 0;

    /** Trip leaders whose guide profile does not exist here yet (the WordPress import has not run). */
    public int $guideMissing = 0;

    public int $settingsSaved = 0;

    public int $settingsUnchanged = 0;

    /** @var list<string> keys of the previous CRM without a setting here */
    public array $settingsUnknown = [];

    /** @var list<string> keys whose value does not pass the rules of the setting */
    public array $settingsInvalid = [];

    /**
     * @return array<string, int>
     */
    public function counts(): array
    {
        return [
            'created' => $this->created,
            'updated' => $this->updated,
            'existing' => $this->existing,
            'rejected' => $this->rejected,
            'two_factor' => $this->withTwoFactor,
            'guide_missing' => $this->guideMissing,
            'settings_saved' => $this->settingsSaved,
            'settings_unchanged' => $this->settingsUnchanged,
            'settings_unknown' => count($this->settingsUnknown),
            'settings_invalid' => count($this->settingsInvalid),
        ];
    }
}
