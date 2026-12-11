<?php

namespace App\Domains\Persons;

/**
 * Kinds of consent (CHECK consents_kind_known). Only the art. 9 consents can be withdrawn on their own in the CRM;
 * withdrawing wipes their block. The terms and the consent of a parent or guardian belong to the booking itself.
 */
enum ConsentKind: string
{
    case Terms = 'voorwaarden';
    case Religion = 'art9_religie';
    case Health = 'art9_gezondheid';
    case Guardian = 'ouder_voogd';

    public function label(): string
    {
        return match ($this) {
            self::Terms => 'Algemene voorwaarden en privacyverklaring',
            self::Religion => 'Kerkgenootschap vastleggen (art. 9)',
            self::Health => 'Gezondheid vastleggen en delen met de reisleiding (art. 9)',
            self::Guardian => 'Aanmelding door ouder of voogd (deelnemer onder 16)',
        };
    }

    public function isWithdrawable(): bool
    {
        return $this->block() !== null;
    }

    /** The block this consent covers (art. 9 only). */
    public function block(): ?PersonBlock
    {
        return match ($this) {
            self::Religion => PersonBlock::Religion,
            self::Health => PersonBlock::Health,
            default => null,
        };
    }
}
