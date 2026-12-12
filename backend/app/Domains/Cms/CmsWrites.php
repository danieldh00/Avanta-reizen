<?php

namespace App\Domains\Cms;

use App\Domains\Audit\AuditLog;
use App\Domains\Media\MediaCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared steps of the CMS writes: who acts, a lock per list for the count limits, and choosing a library photo.
 * Every method runs inside the caller's transaction.
 */
final class CmsWrites
{
    public function __construct(private readonly AuditLog $audit, private readonly MediaCatalog $media) {}

    /** The id of the signed-in user, for the audit log. */
    public static function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }

    /**
     * Serialises the writes on one list (until the end of the transaction), so a count check and the insert after
     * it cannot be overtaken by a second request.
     */
    public function lockList(string $name): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['cms:'.$name]);
    }

    /**
     * Throws a validation error on $field when a list already holds $max rows.
     */
    public function guardCount(int $count, int $max, string $field, string $message): void
    {
        if ($count >= $max) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }

    /**
     * Sets or removes the library photo of a header or term ({"media_id": uuid|null}), with an audit entry when it
     * changes. The photo is locked FOR SHARE, so it cannot be deleted between the check and the save.
     */
    public function setPhoto(Request $request, Model $model, string $action): void
    {
        $request->validate(['media_id' => ['present', 'nullable', 'uuid']], [], ['media_id' => 'foto']);
        $mediaId = $request->input('media_id');
        $mediaId = is_string($mediaId) ? $mediaId : null;
        DB::transaction(function () use ($request, $model, $mediaId, $action): void {
            if ($mediaId !== null && ! $this->media->lockReady([$mediaId])) {
                throw ValidationException::withMessages(['media_id' => 'Kies een foto uit de fotobibliotheek die klaar is.']);
            }
            $model->setAttribute('image_media_id', $mediaId);
            if ($model->isDirty()) {
                $model->save();
                $this->audit->record($action, self::actor($request), $model, ['media_id' => $mediaId]);
            }
        });
    }

    /**
     * The photo of a header or term for a screen, or null.
     *
     * @return array{id: string, title: string, alt_text: string, thumbnail_url: string|null}|null
     */
    public function photo(?string $mediaId): ?array
    {
        return $mediaId === null ? null : ($this->media->tiles([$mediaId])[$mediaId] ?? null);
    }

    /**
     * Writes an audit entry for the signed-in user.
     *
     * @param  array<string, bool|float|int|string|null>  $metadata
     */
    public function record(string $action, Request $request, Model $subject, array $metadata = []): void
    {
        $this->audit->record($action, self::actor($request), $subject, $metadata);
    }
}
