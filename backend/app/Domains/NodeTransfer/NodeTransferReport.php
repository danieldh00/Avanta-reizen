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

    /** Existing trip leaders without a guide profile that were linked to it now. */
    public int $guideLinked = 0;

    /** @var list<string> keys whose value was taken over */
    public array $settingsSaved = [];

    /** @var list<string> keys with a value chosen here that differs from the previous CRM: left alone (no --overwrite) */
    public array $settingsKept = [];

    public int $settingsUnchanged = 0;

    /** @var list<string> keys of the previous CRM without a setting here */
    public array $settingsUnknown = [];

    /** @var list<string> keys whose value does not pass the rules of the setting */
    public array $settingsInvalid = [];

    /**
     * Counts plus the names of the settings that were replaced or left alone, for the audit log.
     *
     * @return array<string, int|string>
     */
    public function auditMetadata(): array
    {
        return $this->counts() + [
            'settings_saved_keys' => implode(',', $this->settingsSaved),
            'settings_kept_keys' => implode(',', $this->settingsKept),
        ];
    }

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
            'guide_linked' => $this->guideLinked,
            'settings_saved' => count($this->settingsSaved),
            'settings_kept' => count($this->settingsKept),
            'settings_unchanged' => $this->settingsUnchanged,
            'settings_unknown' => count($this->settingsUnknown),
            'settings_invalid' => count($this->settingsInvalid),
        ];
    }
}
