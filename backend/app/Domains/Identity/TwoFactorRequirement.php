<?php

namespace App\Domains\Identity;

use App\Domains\Settings\SettingsService;

/**
 * Whether a user must use two-factor authentication, from the setting "Tweestapsverificatie verplicht voor".
 */
class TwoFactorRequirement
{
    public function __construct(private readonly SettingsService $settings) {}

    public function appliesTo(User $user): bool
    {
        return match ($this->settings->get(SecuritySettings::TWO_FACTOR_REQUIRED_FOR)) {
            'iedereen' => true,
            'gegevens' => $user->hasSpecialDataRights(),
            default => false,
        };
    }

    /** The user must use it but has not set it up yet. */
    public function missingFor(User $user): bool
    {
        return ! $user->hasTwoFactor() && $this->appliesTo($user);
    }
}
