<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;
use App\Domains\Identity\UserDirectory;
use App\Domains\Settings\SettingsService;
use App\Domains\Trips\TripDirectory;

/**
 * Who may export which participant lists. Office and administrator (right export.deelnemers for all trips) see every
 * departure with bookings; a trip leader only the trips of the guide profile linked to their account, with the
 * limited list, and identity and health data only inside the window (GuideWindow). Everything is decided on the
 * server; the SPA only hides what the user may not do.
 */
final class ParticipantListAccess
{
    public function __construct(
        private readonly TripDirectory $trips,
        private readonly UserDirectory $users,
        private readonly SettingsService $settings,
    ) {}

    /** Whether the user is limited to their own departures (a trip leader). */
    public function isScoped(User $viewer): bool
    {
        return ! $viewer->hasGlobalPermission(Permission::ExportParticipants);
    }

    /**
     * The trips the user may export for; null = every trip.
     *
     * @return list<string>|null
     */
    public function tripIds(User $viewer): ?array
    {
        if (! $this->isScoped($viewer)) {
            return null;
        }
        $guideId = $this->users->guideIdOf($viewer->id);

        return $guideId === null ? [] : $this->trips->idsGuidedBy($guideId);
    }

    public function window(): GuideWindow
    {
        return GuideWindow::fromSettings($this->settings);
    }

    /**
     * The categories this user may choose for a trip.
     *
     * @return list<ParticipantCategory>
     */
    public function categories(User $viewer, bool $inWindow): array
    {
        if ($this->isScoped($viewer) && ! $inWindow) {
            return [];
        }

        return array_values(array_filter(
            ParticipantCategory::cases(),
            fn (ParticipantCategory $category): bool => $viewer->hasPermission($category->permission()),
        ));
    }
}
