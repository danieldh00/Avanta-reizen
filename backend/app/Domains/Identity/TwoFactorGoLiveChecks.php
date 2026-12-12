<?php

namespace App\Domains\Identity;

use App\Domains\GoLive\GoLiveCheck;
use App\Domains\Settings\SettingsService;

/**
 * Go-live lines for two-factor authentication: everyone with rights on special data has it, and it is required.
 */
final class TwoFactorGoLiveChecks
{
    private const SETTING_HREF = '/app/beheer/instellingen/toegang/tweestaps';

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return list<GoLiveCheck>
     */
    public function __invoke(): array
    {
        $missing = $this->activeSpecialDataUsersWithoutTwoFactor();
        $required = $this->settings->get(SecuritySettings::TWO_FACTOR_REQUIRED_FOR);

        return [
            GoLiveCheck::when(
                $missing === 0,
                'Iedereen met bijzondere gegevens heeft tweestapsverificatie',
                'Alle actieve beheerders, kantoormedewerkers en reisleiders hebben het aan.',
                $missing === 1
                    ? '1 actieve gebruiker met rol beheerder, kantoor of reisleider heeft geen tweestapsverificatie.'
                    : "{$missing} actieve gebruikers met rol beheerder, kantoor of reisleider hebben geen tweestapsverificatie.",
                '/app/gebruikers',
            ),
            GoLiveCheck::when(
                $required !== 'niemand',
                'Tweestapsverificatie verplicht',
                $required === 'iedereen' ? 'Verplicht voor iedereen.' : 'Verplicht voor rollen met toegang tot bijzondere gegevens.',
                'Nog optioneel; zet het op de dag van de overstap op "Rollen met toegang tot bijzondere gegevens".',
                self::SETTING_HREF,
            ),
        ];
    }

    /** Users that are not blocked, whose role gives rights on special data and who have no confirmed second step. */
    private function activeSpecialDataUsersWithoutTwoFactor(): int
    {
        $roles = array_values(array_map(
            fn (Role $role): string => $role->value,
            array_filter(Role::cases(), fn (Role $role): bool => array_any($role->permissions(), fn (Permission $permission): bool => $permission->isSpecialData())),
        ));

        return User::query()
            ->whereIn('role', $roles)
            ->whereNull('blocked_at')
            ->where(fn ($query) => $query->whereNull('two_factor_secret')->orWhereNull('two_factor_confirmed_at'))
            ->count();
    }
}
