<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Audit\AuditLabels;
use App\Domains\Settings\SettingsRegistry;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Participant lists domain: audit labels, the settings group Reisleider and the throttles of the screen and of the
 * exports (30 per 10 minutes per user).
 */
class ParticipantListsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, function (AuditLabels $labels): void {
            $actions = ['participant_list.exported' => 'Deelnemerslijst geëxporteerd (.xlsx)'];
            foreach (ParticipantCategory::cases() as $category) {
                $actions['participant_list.exported.'.$category->value] = 'Deelnemerslijst met '.mb_strtolower($category->label()).' geëxporteerd';
            }
            $labels->actions($actions);
        });
        $this->callAfterResolving(SettingsRegistry::class, fn (SettingsRegistry $registry) => $registry->add(ParticipantListSettings::group()));
        RateLimiter::for('participant-lists', fn (Request $request): Limit => Limit::perMinute(120)->by($this->key($request)));
        RateLimiter::for('participant-list-export', fn (Request $request): Limit => Limit::perMinutes(10, 30)->by($this->key($request)));
    }

    private function key(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
