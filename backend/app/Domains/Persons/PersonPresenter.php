<?php

namespace App\Domains\Persons;

use App\Domains\Identity\Permission;
use App\Domains\Identity\User;

/**
 * The JSON shape of a person: explicitly chosen fields only. The list and the detail never contain sealed data; a
 * block is only shown through RevealPersonBlockController (audited).
 */
final class PersonPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Person $person): array
    {
        return [
            'id' => $person->id,
            'name' => $person->displayName(),
            'first_names' => $person->first_names,
            'last_name' => $person->last_name,
            'email' => $person->email,
            'mobile' => $person->mobile,
            'city' => $person->city,
            'duplicate_of' => $person->duplicate_of,
            'anonymized' => $person->anonymized_at !== null,
            'last_activity_at' => $person->last_activity_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Person $person, User $viewer): array
    {
        $canEdit = $viewer->hasGlobalPermission(Permission::ParticipantsEdit) && $person->anonymized_at === null;
        $consents = $person->consents()->select(['id', 'person_id', 'kind', 'given_by', 'given_via', 'text_version', 'given_at', 'withdrawn_at'])
            ->orderByDesc('given_at')->orderByDesc('id')->get();
        $active = $consents->whereNull('withdrawn_at')->map(fn (Consent $consent): string => $consent->kind->value)->all();

        $plain = [];
        foreach (Person::PLAIN_FIELDS as $name) {
            $plain[$name] = $person->getAttribute($name);
        }

        return ['id' => $person->id, 'name' => $person->displayName()] + $plain + [
            'duplicate_of' => $person->duplicate_of,
            'anonymized_at' => $person->anonymized_at?->toIso8601String(),
            'last_activity_at' => $person->last_activity_at->toIso8601String(),
            'created_at' => $person->created_at->toIso8601String(),
            'can_edit' => $canEdit,
            // Inspection export and erasure (right avg); the export also works for an erased person.
            'can_privacy' => $viewer->hasGlobalPermission(Permission::Privacy),
            'blocks' => array_map(fn (PersonBlock $block): array => [
                'slug' => $block->slug(),
                'label' => $block->label(),
                'filled' => $person->hasBlock($block),
                'can_view' => $viewer->hasGlobalPermission($block->permission()),
                'can_edit' => $canEdit && $viewer->hasGlobalPermission($block->permission()),
                'needs_consent' => $block->consent() !== null,
                'consent_active' => $block->consent() === null || in_array($block->consent()->value, $active, true),
            ], PersonBlock::cases()),
            'consents' => $consents->map(fn (Consent $consent): array => [
                'id' => $consent->id,
                'kind' => $consent->kind->value,
                'label' => $consent->kind->label(),
                'given_by' => $consent->given_by,
                'given_via' => $consent->given_via,
                'text_version' => $consent->text_version,
                'given_at' => $consent->given_at->toIso8601String(),
                'withdrawn_at' => $consent->withdrawn_at?->toIso8601String(),
                'withdrawable' => $canEdit && $consent->kind->isWithdrawable() && $consent->withdrawn_at === null,
            ])->values()->all(),
        ];
    }
}
