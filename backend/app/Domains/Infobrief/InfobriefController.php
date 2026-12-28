<?php

namespace App\Domains\Infobrief;

use App\Domains\Audit\AuditLog;
use App\Domains\Trips\TripDirectory;
use App\Support\Html\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/infobrieven (right "infobrief"): the infobrieven of the departures. Only a draft can be changed or deleted;
 * what was sent stays as record (the overview).
 */
class InfobriefController
{
    /** Most infobrieven in the list. */
    private const LIST_MAX = 300;

    public function __construct(
        private readonly InfobriefPresenter $presenter,
        private readonly TripDirectory $trips,
        private readonly AuditLog $audit,
    ) {}

    /**
     * GET /api/infobrieven?trip_id=: newest first, with the counts per state.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Infobrief::query()->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIST_MAX);
        if ($request->filled('trip_id')) {
            $query->where('trip_id', $request->validate(['trip_id' => ['uuid']])['trip_id']);
        }

        return response()->json(['items' => $this->presenter->rows($query->get())]);
    }

    /**
     * GET /api/infobrieven/reizen: the departures to write an infobrief for: the coming ones first, then those of the
     * last 60 days (a message during the trip or after coming home).
     */
    public function trips(): JsonResponse
    {
        return response()->json(['items' => array_map(fn (array $trip): array => [
            'id' => $trip['id'], 'title' => $trip['title'], 'code' => $trip['code'], 'departure_date' => $trip['departure_date'],
        ], $this->trips->forMessages())]);
    }

    /**
     * POST /api/infobrieven {trip_id, subject?, body_html?, include_new?, include_guardians?}: a new draft.
     */
    public function store(InfobriefRequest $request): JsonResponse
    {
        $infobrief = new Infobrief;
        $infobrief->trip_id = $request->string('trip_id')->value();
        $this->fill($infobrief, $request);
        $infobrief->created_by = $infobrief->updated_by = self::actor($request);
        $infobrief->save();
        $this->audit->record('infobrief.created', self::actor($request), $infobrief, ['trip_id' => $infobrief->trip_id]);

        return response()->json($this->presenter->detail($infobrief), 201);
    }

    /**
     * GET /api/infobrieven/{infobrief}
     */
    public function show(string $infobrief): JsonResponse
    {
        return response()->json($this->presenter->detail(Infobrief::query()->findOrFail($infobrief)));
    }

    /**
     * PATCH /api/infobrieven/{infobrief}: only while it is a draft (409 otherwise).
     */
    public function update(InfobriefRequest $request, string $infobrief): JsonResponse
    {
        $model = DB::transaction(function () use ($request, $infobrief): Infobrief {
            $model = $this->lockedDraft($infobrief, 'Een verzonden infobrief wijzigt niet meer.');
            $this->fill($model, $request);
            $model->updated_by = self::actor($request);
            $model->save();
            $this->audit->record('infobrief.updated', self::actor($request), $model, ['trip_id' => $model->trip_id]);

            return $model;
        });

        return response()->json($this->presenter->detail($model));
    }

    /**
     * DELETE /api/infobrieven/{infobrief}: only a draft (409 otherwise).
     */
    public function destroy(Request $request, string $infobrief): JsonResponse
    {
        DB::transaction(function () use ($request, $infobrief): void {
            $model = $this->lockedDraft($infobrief, 'Een verzonden infobrief blijft bewaard.');
            $model->delete();
            $this->audit->record('infobrief.deleted', self::actor($request), null, ['infobrief_id' => $model->id, 'trip_id' => $model->trip_id]);
        });

        return response()->json(['message' => 'Concept verwijderd.']);
    }

    /**
     * The draft under a row lock, the same lock that sending takes: a change or removal at the moment someone presses
     * Versturen either comes first or is refused (409), never halfway.
     */
    private function lockedDraft(string $id, string $refusal): Infobrief
    {
        $model = Infobrief::query()->lockForUpdate()->findOrFail($id);
        abort_unless($model->status === InfobriefStatus::Draft, 409, $refusal);

        return $model;
    }

    private function fill(Infobrief $infobrief, InfobriefRequest $request): void
    {
        if ($request->has('subject')) {
            $infobrief->subject = trim($request->string('subject')->value());
        }
        if ($request->has('body_html')) {
            $infobrief->body_html = (new HtmlSanitizer)->clean($request->string('body_html')->value());
        }
        foreach (['include_new', 'include_guardians'] as $flag) {
            if ($request->has($flag)) {
                $infobrief->{$flag} = $request->boolean($flag);
            }
        }
    }

    public static function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
