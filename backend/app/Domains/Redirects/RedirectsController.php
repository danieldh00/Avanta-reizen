<?php

namespace App\Domains\Redirects;

use App\Domains\Audit\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * /api/doorverwijzingen (redirects of the public site, right "content") and /api/niet-gevonden (the 404 log).
 * Creating a redirect also removes the 404 entry of the same address.
 */
class RedirectsController
{
    /** Most redirects; the list is read in one answer. */
    public const MAX = 5000;

    public function __construct(private readonly AuditLog $audit) {}

    public function index(): JsonResponse
    {
        $rows = Redirect::query()->orderBy('from_path')->limit(self::MAX)->get();

        return response()->json(['data' => $rows->map($this->present(...))->all(), 'total' => Redirect::query()->count()]);
    }

    public function show(Redirect $redirect): JsonResponse
    {
        return response()->json($this->present($redirect));
    }

    public function store(RedirectRequest $request): JsonResponse
    {
        $values = $request->values();
        $redirect = DB::transaction(function () use ($request, $values): Redirect {
            $this->lock();
            if (Redirect::query()->count() >= self::MAX) {
                throw ValidationException::withMessages(['from_path' => 'Er zijn hoogstens '.self::MAX.' doorverwijzingen.']);
            }
            $this->guardLoop($values['from_path'] ?? '', $values['to_url'] ?? '', null);
            $redirect = new Redirect($values);
            $redirect->created_by = $this->actor($request);
            $redirect->save();
            NotFoundEntry::query()->where('path', $redirect->from_path)->delete();
            $this->audit->record('redirect.created', $this->actor($request), $redirect, ['from' => $redirect->from_path]);

            return $redirect;
        });

        return response()->json($this->present($redirect->refresh()), 201);
    }

    public function update(RedirectRequest $request, Redirect $redirect): JsonResponse
    {
        $values = $request->values();
        DB::transaction(function () use ($request, $redirect, $values): void {
            $this->lock();
            $redirect->fill($values);
            if ($redirect->isDirty()) {
                $this->guardLoop($redirect->from_path, $redirect->to_url, $redirect->id);
                $redirect->save();
                NotFoundEntry::query()->where('path', $redirect->from_path)->delete();
                $this->audit->record('redirect.updated', $this->actor($request), $redirect, ['fields' => implode(',', array_keys($values))]);
            }
        });

        return response()->json($this->present($redirect->refresh()));
    }

    public function destroy(Request $request, Redirect $redirect): Response
    {
        DB::transaction(function () use ($request, $redirect): void {
            if (Redirect::query()->whereKey($redirect->id)->delete() === 1) {
                $this->audit->record('redirect.deleted', $this->actor($request), $redirect, ['from' => $redirect->from_path]);
            }
        });

        return response()->noContent();
    }

    /**
     * GET /api/niet-gevonden: the most asked addresses that were not found.
     */
    public function notFound(): JsonResponse
    {
        $rows = NotFoundEntry::query()->orderByDesc('hits')->orderByDesc('last_seen_at')->limit(NotFoundEntry::MAX)->get();

        return response()->json(['data' => $rows->map(fn (NotFoundEntry $entry): array => [
            'id' => $entry->id,
            'path' => $entry->path,
            'hits' => $entry->hits,
            'referrer_host' => $entry->referrer_host,
            'first_seen_at' => $entry->first_seen_at->toIso8601String(),
            'last_seen_at' => $entry->last_seen_at->toIso8601String(),
        ])->all()]);
    }

    /**
     * DELETE /api/niet-gevonden/{entry}: ignore an address (it comes back when it is asked for again).
     */
    public function forget(NotFoundEntry $entry): Response
    {
        $entry->delete();

        return response()->noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Redirect $redirect): array
    {
        return [
            'id' => $redirect->id,
            'from_path' => $redirect->from_path,
            'to_url' => $redirect->to_url,
            'status' => $redirect->status,
            'note' => $redirect->note,
            'hits' => $redirect->hits,
            'last_hit_at' => $redirect->last_hit_at?->toIso8601String(),
            'updated_at' => $redirect->updated_at->toIso8601String(),
        ];
    }

    /**
     * One writer at a time: the loop check below and the save cannot be overtaken by a second request.
     */
    private function lock(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['redirects']);
    }

    private function guardLoop(mixed $from, mixed $to, ?string $exceptId): void
    {
        if (is_string($from) && is_string($to) && Redirect::wouldLoop($from, $to, $exceptId)) {
            throw ValidationException::withMessages(['to_url' => 'Dit zou een lus met een andere doorverwijzing maken. Pas die eerst aan.']);
        }
    }

    private function actor(Request $request): ?string
    {
        $id = $request->user()?->getAuthIdentifier();

        return is_string($id) ? $id : null;
    }
}
