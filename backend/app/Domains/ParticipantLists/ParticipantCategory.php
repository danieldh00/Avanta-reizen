<?php

namespace App\Domains\ParticipantLists;

use App\Domains\Identity\Permission;
use App\Domains\Persons\PersonBlock;

/**
 * The categories of special or identity data a user can tick per export (slugs as in the old CRM and the audit log).
 * Each needs its own right; the trip leader may only choose them inside the window around the departure.
 */
enum ParticipantCategory: string
{
    case Identity = 'identiteit';
    case Health = 'gezondheid';
    case Religion = 'religie';

    public function label(): string
    {
        return match ($this) {
            self::Identity => 'Identiteitsgegevens (geboortedatum, nationaliteit, paspoort of ID-kaart)',
            self::Health => 'Medische bijzonderheden, noodnummer en ouder of voogd (onder 16)',
            self::Religion => 'Kerkgenootschap',
        };
    }

    public function permission(): Permission
    {
        return match ($this) {
            self::Identity => Permission::DataIdentity,
            self::Health => Permission::DataHealth,
            self::Religion => Permission::DataReligion,
        };
    }

    /**
     * @return list<PersonBlock>
     */
    public function blocks(): array
    {
        return match ($this) {
            self::Identity => [PersonBlock::Identity],
            self::Health => [PersonBlock::Health, PersonBlock::Emergency, PersonBlock::Guardian],
            self::Religion => [PersonBlock::Religion],
        };
    }

    /**
     * The columns this category adds: label, block, field and how to show the value.
     *
     * @return list<array{0: string, 1: PersonBlock, 2: string, 3: string}> kind: text, date or document
     */
    public function columns(): array
    {
        return match ($this) {
            self::Identity => [
                ['Geboortedatum', PersonBlock::Identity, 'birth_date', 'date'],
                ['Nationaliteit', PersonBlock::Identity, 'nationality', 'text'],
                ['Paspoort of ID-kaart', PersonBlock::Identity, 'document_type', 'document'],
                ['Documentnummer', PersonBlock::Identity, 'document_number', 'text'],
                ['Document geldig tot', PersonBlock::Identity, 'document_valid_until', 'date'],
            ],
            self::Health => [
                ['Medische bijzonderheden', PersonBlock::Health, 'particulars', 'text'],
                ['Noodnummer', PersonBlock::Emergency, 'emergency_phone', 'text'],
                ['Ouder of voogd', PersonBlock::Guardian, 'guardian_name', 'text'],
                ['Telefoon ouder of voogd', PersonBlock::Guardian, 'guardian_phone', 'text'],
                ['E-mail ouder of voogd', PersonBlock::Guardian, 'guardian_email', 'text'],
            ],
            self::Religion => [['Kerkgenootschap', PersonBlock::Religion, 'church', 'text']],
        };
    }
}
