<?php

namespace App\Domains\Persons;

/**
 * Records the consents given with a booking (terms, art. 9 per block, parent or guardian), with the text version of
 * the form. For other domains: they never write the consents table themselves.
 */
final class ConsentLedger
{
    /**
     * @param  list<ConsentKind>  $kinds
     */
    public function record(string $personId, ?string $bookingId, array $kinds, string $givenBy, string $textVersion): void
    {
        foreach (array_unique($kinds, SORT_REGULAR) as $kind) {
            $consent = new Consent(['booking_id' => $bookingId, 'kind' => $kind->value, 'given_by' => $givenBy, 'text_version' => $textVersion]);
            $consent->person_id = $personId;
            $consent->save();
        }
    }
}
