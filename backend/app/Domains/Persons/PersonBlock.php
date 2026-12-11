<?php

namespace App\Domains\Persons;

use App\Domains\Identity\Permission;

/**
 * The sealed blocks of a person (one column each, cast SealedJson). Each block has its own right to view it; the two
 * blocks with special data (GDPR art. 9) also need an active consent before office may fill them.
 */
enum PersonBlock: string
{
    case Identity = 'identity_data';
    case Religion = 'special_data';
    case Health = 'health_data';
    case Emergency = 'emergency_data';
    case Guardian = 'guardian_data';

    /** Slug in the URL and in audit actions (the same as in the old CRM). */
    public function slug(): string
    {
        return match ($this) {
            self::Identity => 'identiteit',
            self::Religion => 'religie',
            self::Health => 'gezondheid',
            self::Emergency => 'noodnummer',
            self::Guardian => 'ouder',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Identity => 'Identiteit en paspoort',
            self::Religion => 'Kerkgenootschap',
            self::Health => 'Bijzonderheden (gezondheid)',
            self::Emergency => 'Noodnummer',
            self::Guardian => 'Ouder of voogd (deelnemer onder 16)',
        };
    }

    /** The right to view (and, with deelnemers.wijzigen, to change) this block. */
    public function permission(): Permission
    {
        return match ($this) {
            self::Identity => Permission::DataIdentity,
            self::Religion => Permission::DataReligion,
            // Whoever must call in an emergency also needs the parent of a minor.
            self::Health, self::Emergency, self::Guardian => Permission::DataHealth,
        };
    }

    /** The consent this block needs (art. 9 only). */
    public function consent(): ?ConsentKind
    {
        return match ($this) {
            self::Religion => ConsentKind::Religion,
            self::Health => ConsentKind::Health,
            default => null,
        };
    }

    /**
     * Validation rules per field of the block (the same fields and limits as the booking form).
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $text = fn (int $max): array => ['nullable', 'string', 'max:'.$max, 'not_regex:/[\x{0000}-\x{0008}\x{000B}-\x{001F}\x{007F}]/u'];

        return match ($this) {
            self::Identity => [
                'birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
                'nationality' => $text(60),
                'document_type' => ['nullable', 'in:paspoort,id-kaart,aanvragen'],
                'document_number' => $text(20),
                'document_valid_until' => ['nullable', 'date_format:Y-m-d'],
            ],
            self::Religion => ['church' => $text(120)],
            self::Health => ['particulars' => $text(2000)],
            self::Emergency => ['emergency_phone' => $text(30)],
            self::Guardian => [
                'guardian_name' => $text(160),
                'guardian_relation' => ['nullable', 'in:ouder,voogd'],
                'guardian_email' => ['nullable', 'string', 'email:rfc', 'max:200'],
                'guardian_phone' => $text(30),
            ],
        };
    }

    /**
     * @return list<string>
     */
    public function fields(): array
    {
        return array_keys($this->rules());
    }

    public static function fromSlug(string $slug): ?self
    {
        foreach (self::cases() as $block) {
            if ($block->slug() === $slug) {
                return $block;
            }
        }

        return null;
    }

    /**
     * Slugs for a route constraint.
     */
    public static function slugPattern(): string
    {
        return implode('|', array_map(fn (self $block): string => $block->slug(), self::cases()));
    }
}
