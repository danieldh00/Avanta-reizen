<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLabels;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Photo library: throttles for browsing and for uploads (an upload costs a queue job with image processing).
 * A gallery holds 40 photos, so choosing a whole gallery at once must fit in a minute.
 */
class MediaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving(AuditLabels::class, fn (AuditLabels $labels) => $labels
            ->actions([
                'media.uploaded' => 'Foto geüpload',
                'media.updated' => 'Foto gewijzigd',
                'media.deleted' => 'Foto verwijderd',
            ])
            ->subject(Media::class, 'Foto'));
        RateLimiter::for('media', fn (Request $request): Limit => Limit::perMinute(120)->by($this->key($request)));
        RateLimiter::for('media-upload', fn (Request $request): array => [
            Limit::perMinute(60)->by('minute:'.$this->key($request)),
            Limit::perHour(400)->by('hour:'.$this->key($request)),
        ]);
    }

    private function key(Request $request): string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : (string) $request->ip();
    }
}
