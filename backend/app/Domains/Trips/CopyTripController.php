<?php

namespace App\Domains\Trips;

use App\Domains\Audit\AuditLog;
use App\Domains\Guides\GuideDirectory;
use App\Domains\Media\MediaCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * POST /api/reizen/{trip}/kopieren: copies a trip to a new departure ({"departure_date": "Y-m-d"}). The copy keeps
 * the texts, prices, guide, categories, photos and gallery; it starts offline, not fully booked and not guaranteed,
 * without status text. An offer with an end date is not copied (regular price instead). Its address is the title plus the
 * year of departure, with a number when that address is taken.
 */
class CopyTripController
{
    /** Fields that a copy does not take over. */
    private const NOT_COPIED = ['id', 'legacy_post', 'slug', 'departure_date', 'offer_until', 'status_label', 'guaranteed',
        'fully_booked', 'published', 'created_at', 'updated_at'];

    public function __construct(private readonly GuideDirectory $guides, private readonly MediaCatalog $media) {}

    public function __invoke(Request $request, Trip $trip, AuditLog $audit, TripPresenter $presenter): JsonResponse
    {
        $request->validate(['departure_date' => ['required', ...TripRequest::DATE]],
            array_fill_keys(['departure_date.date_format', 'departure_date.after_or_equal', 'departure_date.before'], TripRequest::DATE_MESSAGE), ['departure_date' => 'vertrekdatum']);
        $departure = $request->string('departure_date')->value();
        $userId = $request->user()?->getAuthIdentifier();

        $copy = DB::transaction(function () use ($trip, $departure, $audit, $userId): Trip {
            $source = Trip::query()->sharedLock()->findOrFail($trip->id);
            $copy = new Trip;
            $copy->forceFill(array_diff_key($source->getAttributes(), array_flip(self::NOT_COPIED)));
            // An offer with an end date belongs to the old departure: the copy gets the normal price, not a discount without end.
            if ($source->offer_until !== null) {
                $copy->forceFill(['price_cents' => $source->old_price_cents ?? $source->price_cents, 'old_price_cents' => null]);
            }
            $copy->departure_date = Carbon::createFromFormat('Y-m-d', $departure) ?: Carbon::now();
            $copy->slug = $this->freeSlug($source->title, substr($departure, 0, 4));
            // The guide cannot be gone (restrictOnDelete while the source uses it); it is locked like on a save.
            // A photo that is no longer ready is left out of the copy.
            if (is_string($copy->guide_id)) {
                $this->guides->lockExisting($copy->guide_id);
            }
            $galleryIds = $source->galleryIds();
            $ready = $this->media->lockReadyIds(array_values(array_filter([$copy->hero_media_id, $copy->card_media_id, ...$galleryIds], is_string(...))));
            $copy->hero_media_id = in_array($copy->hero_media_id, $ready, true) ? $copy->hero_media_id : null;
            $copy->card_media_id = in_array($copy->card_media_id, $ready, true) ? $copy->card_media_id : null;
            $copy->save();
            $copy->categories()->sync($source->categories()->pluck('trip_categories.id')->all());
            TripGallery::replace($copy->id, array_values(array_intersect($galleryIds, $ready)));
            $audit->record('trip.copied', is_string($userId) ? $userId : null, $copy, ['source' => $source->slug]);

            return $copy;
        });

        return response()->json($presenter->detail($copy->refresh()), 201);
    }

    /**
     * The title as an address with the year, made unique with -2, -3, ... (a guard lock serialises copies).
     */
    private function freeSlug(string $title, string $year): string
    {
        DB::statement('SELECT pg_advisory_xact_lock(hashtext(?))', ['trip-slug']);
        $base = rtrim(Str::limit(Str::slug($title), 70, ''), '-');
        $base = ($base === '' ? 'reis' : $base).'-'.$year;
        $slug = $base;
        for ($number = 2; Trip::query()->where('slug', $slug)->exists(); $number++) {
            $slug = $base.'-'.$number;
        }

        return $slug;
    }
}
