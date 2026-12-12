<?php

namespace App\Domains\Cms;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/lijstpaginas: the headers above Reizen, Reisleiders, Blog, FAQ and the booking form. The five rows exist from
 * the migration on; this screen only changes them.
 */
class ListHeaderController
{
    public function __construct(private readonly CmsWrites $writes) {}

    public function index(): JsonResponse
    {
        $headers = ListHeader::query()->get()->keyBy(fn (ListHeader $header): string => $header->key->value);
        $data = [];
        foreach (ListPage::cases() as $page) {
            $header = $headers->get($page->value);
            if ($header instanceof ListHeader) {
                $data[] = $this->present($header);
            }
        }

        return response()->json(['data' => $data]);
    }

    public function show(ListHeader $header): JsonResponse
    {
        return response()->json($this->present($header));
    }

    public function update(ListHeaderRequest $request, ListHeader $header): JsonResponse
    {
        $values = $request->values();
        DB::transaction(function () use ($request, $header, $values): void {
            $header->fill($values);
            if ($header->isDirty()) {
                $header->save();
                $this->writes->record('list_header.updated', $request, $header, ['fields' => implode(',', array_keys($values))]);
            }
        });

        return response()->json($this->present($header->refresh()));
    }

    public function image(Request $request, ListHeader $header): JsonResponse
    {
        $this->writes->setPhoto($request, $header, 'list_header.image_set');

        return response()->json($this->present($header->refresh()));
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ListHeader $header): array
    {
        return [
            'key' => $header->key->value,
            'label' => $header->key->label(),
            'path' => $header->key->path(),
            'pretitle' => $header->pretitle,
            'title' => $header->title,
            'introduction' => $header->introduction,
            'image' => $this->writes->photo($header->image_media_id),
            'updated_at' => $header->updated_at->toIso8601String(),
        ];
    }
}
