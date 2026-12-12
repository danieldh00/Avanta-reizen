<?php

namespace App\Domains\Persons;

/**
 * Dutch labels of the fields of a person, the same as on the booking form and in the SPA. Used where the server
 * writes the fields itself (the inspection export).
 */
final class PersonLabels
{
    /** @var array<string, string> */
    private const PLAIN = [
        'gender' => 'Geslacht',
        'first_names' => 'Voornamen (volgens paspoort)',
        'call_name' => 'Roepnaam',
        'last_name' => 'Achternaam',
        'email' => 'E-mailadres',
        'mobile' => 'Mobiel',
        'phone' => 'Telefoon',
        'street' => 'Straat en huisnummer',
        'postal_code' => 'Postcode',
        'city' => 'Woonplaats',
        'occupation' => 'Beroep',
    ];

    /** @var array<string, string> */
    private const BLOCK_FIELDS = [
        'birth_date' => 'Geboortedatum',
        'nationality' => 'Nationaliteit',
        'document_type' => 'Paspoort of ID-kaart',
        'document_number' => 'Documentnummer',
        'document_valid_until' => 'Geldig tot',
        'church' => 'Kerkgenootschap',
        'particulars' => 'Bijzonderheden',
        'emergency_phone' => 'Noodnummer tijdens de reis',
        'guardian_name' => 'Naam ouder of voogd',
        'guardian_relation' => 'Ouder of voogd',
        'guardian_email' => 'E-mailadres ouder of voogd',
        'guardian_phone' => 'Telefoonnummer ouder of voogd',
    ];

    public static function field(string $name): string
    {
        return self::PLAIN[$name] ?? self::BLOCK_FIELDS[$name] ?? $name;
    }
}
