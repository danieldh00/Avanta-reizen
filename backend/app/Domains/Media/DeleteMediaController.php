<?php

namespace App\Domains\Media;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * DELETE /api/media/{media}: removes a photo and its files. A photo that is still in use answers 409 with the places:
 * the foreign keys would silently empty them (SET NULL and CASCADE). The row goes first, the files only after the commit.
 */
class DeleteMediaController
{
    /** Most places the message names. */
    private const NAMED = 5;

    public function __invoke(Request $request, Media $media, AuditLog $audit, PhotoUsage $usage): Response
    {
        $paths = array_values($media->variants);
        $userId = $request->user()?->getAuthIdentifier();
        DB::transaction(function () use ($media, $audit, $usage, $userId): void {
            // Who links a photo locks it FOR SHARE first (MediaCatalog::lockReady), so no new use slips in after this check.
            Media::query()->lockForUpdate()->findOrFail($media->id);
            $places = $usage->places($media->id);
            abort_if($places !== [], 409, self::refusal($places));
            $audit->record('media.deleted', is_string($userId) ? $userId : null, $media);
            $media->delete();
        });
        Storage::disk(Media::DISK)->delete($paths);

        return response()->noContent();
    }

    /**
     * @param  list<string>  $places
     */
    private static function refusal(array $places): string
    {
        $more = count($places) - self::NAMED;

        return 'Deze foto is nog in gebruik: '.implode(', ', array_slice($places, 0, self::NAMED))
            .($more > 0 ? ' en nog '.$more.' '.($more === 1 ? 'andere plek' : 'andere plekken') : '').'. Kies daar eerst een andere foto.';
    }
}
