<?php

namespace App\Domains\Identity;

/**
 * The roles: fixed bundles of rights, the same as the current app (app/src/crm/rights.js). A user has at most one
 * role; without a role a user has no rights at all.
 */
enum Role: string
{
    case Administrator = 'beheerder';
    case Office = 'kantoor';
    case TripLeader = 'reisleider';
    case Accounting = 'boekhouding';
    case Editor = 'redacteur';

    /** Dutch name for the screen. */
    public function label(): string
    {
        return match ($this) {
            self::Administrator => 'Beheerder',
            self::Office => 'Kantoor',
            self::TripLeader => 'Reisleider',
            self::Accounting => 'Boekhouding',
            self::Editor => 'Redacteur',
        };
    }

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Administrator => Permission::cases(),
            self::Office => [
                Permission::Trips, Permission::Bookings, Permission::Messages, Permission::Newsletter,
                Permission::Participants, Permission::ParticipantsEdit, Permission::DataIdentity,
                Permission::DataHealth, Permission::Payments, Permission::ExportParticipants, Permission::Privacy,
                Permission::Kpis, Permission::Media, Permission::Content,
            ],
            self::TripLeader => [
                Permission::Bookings, Permission::Participants, Permission::DataIdentity, Permission::DataHealth,
                Permission::ExportParticipants,
            ],
            self::Accounting => [Permission::Participants, Permission::Payments, Permission::Invoices, Permission::Kpis],
            self::Editor => [Permission::Media, Permission::Content],
        };
    }

    /**
     * Whether the rights of this role only apply to the user's own departures. Such a query must filter on the
     * user's departures itself; a screen without that filter checks User::hasGlobalPermission instead.
     */
    public function isTripScoped(): bool
    {
        return $this === self::TripLeader;
    }
}
