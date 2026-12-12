<?php

namespace App\Domains\Contact;

use App\Domains\Identity\UserDirectory;
use App\Domains\Trips\TripDirectory;

/**
 * The JSON shape of contact messages: explicitly chosen fields, the trip from TripDirectory and the name of the user
 * who handled it from UserDirectory (one query each per page). The list leaves out the message text.
 */
final class MessagePresenter
{
    public function __construct(private readonly TripDirectory $trips, private readonly UserDirectory $users) {}

    /**
     * @param  list<ContactMessage>  $messages
     * @return list<array<string, mixed>>
     */
    public function summaries(array $messages): array
    {
        $trips = $this->trips->summariesFor(array_values(array_filter(array_map(fn (ContactMessage $message): ?string => $message->trip_id, $messages))));

        return array_map(fn (ContactMessage $message): array => [
            'id' => $message->id,
            'name' => $message->name,
            'email' => $message->email,
            'subject' => $message->subject,
            'status' => $message->status->value,
            'status_label' => $message->status->label(),
            'created_at' => $message->created_at->toIso8601String(),
            'trip' => self::trip($message->trip_id === null ? null : ($trips[$message->trip_id] ?? null)),
        ], $messages);
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(ContactMessage $message): array
    {
        $summary = $this->summaries([$message])[0];
        $handledBy = $message->handled_by === null ? null : ($this->users->namesFor([$message->handled_by])[$message->handled_by] ?? null);

        return $summary + [
            'phone' => $message->phone,
            'message' => $message->message,
            'consent_at' => $message->consent_at->toIso8601String(),
            'handled_at' => $message->handled_at?->toIso8601String(),
            'handled_by_name' => $handledBy,
            'note' => $message->note,
        ];
    }

    /**
     * @param  array{id: string, title: string, code: string|null, departure_date: string}|null  $trip
     * @return array{id: string, title: string, code: string|null, departure_date: string}|null
     */
    private static function trip(?array $trip): ?array
    {
        return $trip === null ? null : [
            'id' => $trip['id'], 'title' => $trip['title'], 'code' => $trip['code'], 'departure_date' => $trip['departure_date'],
        ];
    }
}
