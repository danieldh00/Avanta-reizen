<?php

namespace App\Domains\Persons;

use App\Domains\Identity\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/deelnemers/{person}/samenvoegen: what merging this possible duplicate would do (right deelnemers.wijzigen).
 * The readable fields of both persons, per block only whether it is filled, whether both sides contradict each other
 * and whether its consent was withdrawn (the content stays behind *Toon*), and the trips both are booked on.
 */
class ShowMergeController
{
    public function __invoke(Request $request, Person $person, PersonMerger $merger, PersonBookings $bookings): JsonResponse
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

        $comparisons = UnreadableBlock::guard($person->id, fn (): array => $merger->compare($original, $person));

        return response()->json(['data' => [
            'original' => self::side($original),
            'duplicate' => self::side($person),
            'fields' => $fields,
            'blocks' => array_map(fn (PersonBlock $block): array => [
                'slug' => $block->slug(),
                'label' => $block->label(),
                'original_filled' => $original->hasBlock($block),
                'duplicate_filled' => $person->hasBlock($block),
                'differs' => $comparisons[$block->slug()]->differs(),
                'consent_ended' => $comparisons[$block->slug()]->consentEnded,
                'can_choose' => $viewer->hasGlobalPermission($block->permission()),
            ], PersonBlock::cases()),
            'same_trips' => $bookings->onSameTrip($original->id, $person->id),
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
