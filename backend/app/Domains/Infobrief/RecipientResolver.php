<?php

namespace App\Domains\Infobrief;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Persons\PersonMailAddresses;
use App\Domains\Trips\TripDirectory;

/**
 * Works out who an infobrief goes to, as it is now: per booking the participant and (when switched on and there is
 * one) the parent or guardian of who is under 16 on the day of departure, with who is skipped and why. The same address (also participant and parent) counts
 * once. Addresses stay in memory: the result holds names and states only. A departure with more than MAX_BOOKINGS
 * bookings is refused (`too_many`) rather than cut off silently.
 */
final class RecipientResolver
{
    public const MAX_BOOKINGS = 1000;

    /** Why a recipient is skipped whose address already gets the mail. */
    public const SAME_ADDRESS = 'zelfde e-mailadres als een andere ontvanger';

    public function __construct(private readonly BookingDirectory $bookings, private readonly PersonMailAddresses $addresses, private readonly TripDirectory $trips) {}

    /**
     * @return array{list: list<array{booking_id: string, role: RecipientRole, name: string, status: RecipientStatus, note: string}>, too_many: bool}
     */
    public function resolve(Infobrief $infobrief): array
    {
        $bookings = $this->bookings->forMailing($infobrief->trip_id, $infobrief->include_new, self::MAX_BOOKINGS + 1);
        if (count($bookings) > self::MAX_BOOKINGS) {
            return ['list' => [], 'too_many' => true];
        }
        $persons = $this->addresses->for(array_column($bookings, 'person_id'), $this->departure($infobrief->trip_id));
        usort($bookings, fn (array $left, array $right): int => [mb_strtolower($persons[$left['person_id']]['last_name'] ?? ''), $left['id']]
            <=> [mb_strtolower($persons[$right['person_id']]['last_name'] ?? ''), $right['id']]);

        $seen = [];
        $list = [];
        $add = function (string $bookingId, RecipientRole $role, string $name, string $email, string $missing) use (&$seen, &$list): void {
            $key = mb_strtolower(trim($email));
            $note = '';
            if ($key === '') {
                $note = $missing;
            } elseif (filter_var($key, FILTER_VALIDATE_EMAIL) === false) {
                $note = 'geen geldig e-mailadres';
            } elseif (isset($seen[$key])) {
                $note = self::SAME_ADDRESS;
            }
            if ($note === '') {
                $seen[$key] = true;
            }
            $list[] = ['booking_id' => $bookingId, 'role' => $role, 'name' => $name,
                'status' => $note === '' ? RecipientStatus::Queued : RecipientStatus::Skipped, 'note' => $note];
        };
        foreach ($bookings as $booking) {
            $person = $persons[$booking['person_id']] ?? null;
            if ($person === null) {
                continue;
            }
            $add($booking['id'], RecipientRole::Participant, $person['name'], $person['email'], 'geen e-mailadres');
            if ($infobrief->include_guardians && $person['has_guardian']) {
                $add($booking['id'], RecipientRole::Guardian, 'Ouder of voogd van '.$person['name'], $person['guardian_email'],
                    $person['guardian_unreadable'] ? 'gegevens van de ouder niet te openen' : 'geen e-mailadres');
            }
        }

        return ['list' => $list, 'too_many' => false];
    }

    /**
     * The address and names for one recipient at the moment of sending; null when the person is gone or erased, or the
     * address is missing or invalid (the caller marks the recipient as skipped or failed).
     *
     * @return array{email: string, call_name: string}|null
     */
    public function addressFor(string $bookingId, RecipientRole $role): ?array
    {
        $booking = $this->bookings->find($bookingId);
        if ($booking === null || $booking['anonymized']) {
            return null;
        }
        $person = $this->addresses->for([$booking['person_id']], $this->departure($booking['trip_id']))[$booking['person_id']] ?? null;
        if ($person === null) {
            return null;
        }
        $email = $role === RecipientRole::Guardian ? $person['guardian_email'] : $person['email'];

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : ['email' => $email, 'call_name' => $person['call_name']];
    }

    private function departure(string $tripId): ?string
    {
        return $this->trips->summariesFor([$tripId])[$tripId]['departure_date'] ?? null;
    }

    /**
     * The first of these recipients whose booking is not cancelled and who has the given address now, or null. Reads
     * all bookings and persons at once.
     *
     * @param  iterable<InfobriefRecipient>  $recipients
     */
    public function firstWithAddress(iterable $recipients, string $email): ?InfobriefRecipient
    {
        $candidates = [];
        foreach ($recipients as $recipient) {
            if ($recipient->booking_id !== null) {
                $candidates[] = ['recipient' => $recipient, 'booking_id' => $recipient->booking_id];
            }
        }
        $bookings = array_filter($this->bookings->findMany(array_column($candidates, 'booking_id')),
            fn (array $booking): bool => ! $booking['cancelled'] && ! $booking['anonymized']);
        $persons = $this->addresses->for(array_column($bookings, 'person_id'));
        $wanted = mb_strtolower(trim($email));
        foreach ($candidates as $candidate) {
            $person = $persons[$bookings[$candidate['booking_id']]['person_id'] ?? ''] ?? null;
            $address = $candidate['recipient']->role === RecipientRole::Guardian ? $person['guardian_email'] ?? '' : $person['email'] ?? '';
            if (mb_strtolower(trim($address)) === $wanted) {
                return $candidate['recipient'];
            }
        }

        return null;
    }

    /**
     * Whether the booking was cancelled after the mailing started: that person gets no mail about the trip any more.
     */
    public function isCancelled(string $bookingId): bool
    {
        return $this->bookings->find($bookingId)['cancelled'] ?? false;
    }

    /**
     * Counts of a resolved list for the screen: who gets the mail and how many are skipped.
     *
     * @param  list<array{role: RecipientRole, status: RecipientStatus}>  $list
     * @return array{total: int, participants: int, guardians: int, skipped: int}
     */
    public static function counts(array $list): array
    {
        $sending = array_filter($list, fn (array $item): bool => $item['status'] === RecipientStatus::Queued);

        return [
            'total' => count($sending),
            'participants' => count(array_filter($sending, fn (array $item): bool => $item['role'] === RecipientRole::Participant)),
            'guardians' => count(array_filter($sending, fn (array $item): bool => $item['role'] === RecipientRole::Guardian)),
            'skipped' => count($list) - count($sending),
        ];
    }
}
