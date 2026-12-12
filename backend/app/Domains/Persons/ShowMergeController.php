<?php

namespace App\Domains\Persons;

use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/deelnemers/{person}/samenvoegen: what merging this possible duplicate would do (right deelnemers.wijzigen).
 * The readable fields of both persons, and per block only whether it is filled: the content stays behind *Toon*.
 */
class ShowMergeController
{
    public function __invoke(Request $request, Person $person): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        $original = $person->duplicate_of === null ? null : Person::query()->find($person->duplicate_of);
        abort_if($original === null, 404, 'Deze deelnemer is geen mogelijk dubbel.');

        $fields = [];
        foreach (Person::PLAIN_FIELDS as $name) {
            $fields[] = [
                'name' => $name,
                'original' => $original->plain($name),
                'duplicate' => $person->plain($name),
            ];
        }

        return response()->json(['data' => [
            'original' => self::side($original),
            'duplicate' => self::side($person),
            'fields' => $fields,
            'blocks' => array_map(fn (PersonBlock $block): array => [
                'slug' => $block->slug(),
                'label' => $block->label(),
                'original_filled' => $original->hasBlock($block),
                'duplicate_filled' => $person->hasBlock($block),
                'can_choose' => $viewer->hasGlobalPermission($block->permission()),
            ], PersonBlock::cases()),
        ]]);
    }

    /**
     * @return array{id: string, name: string, created_at: string, consents: int}
     */
    private static function side(Person $person): array
    {
        return [
            'id' => $person->id,
            'name' => $person->displayName(),
            'created_at' => $person->created_at->toIso8601String(),
            'consents' => $person->consents()->count(),
        ];
    }
}
