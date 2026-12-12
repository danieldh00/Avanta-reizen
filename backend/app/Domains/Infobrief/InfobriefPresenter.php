<?php

namespace App\Domains\Infobrief;

use App\Domains\Bookings\BookingDirectory;
use App\Domains\Persons\PersonMailAddresses;
use App\Domains\Trips\TripDirectory;

/**
 * The JSON shape of an infobrief: list rows with counts, and the detail with the recipients (names only, never an
 * address). For a draft the recipients are the ones it would go to now; after sending they are the fixed rows.
 */
final class InfobriefPresenter
{
    public function __construct(
        private readonly TripDirectory $trips,
        private readonly RecipientResolver $resolver,
        private readonly BookingDirectory $bookings,
        private readonly PersonMailAddresses $addresses,
    ) {}

    /**
     * @param  iterable<Infobrief>  $infobrieven
     * @return list<array<string, mixed>>
     */
    public function rows(iterable $infobrieven): array
    {
        $list = [...$infobrieven];
        $trips = $this->trips->summariesFor(array_values(array_unique(array_map(fn (Infobrief $item): string => $item->trip_id, $list))));
        $counts = [];
        $ids = array_map(fn (Infobrief $item): string => $item->id, $list);
        if ($ids !== []) {
            foreach (InfobriefRecipient::query()->selectRaw('infobrief_id, status, count(*) as total')->whereIn('infobrief_id', $ids)
                ->groupBy('infobrief_id', 'status')->get() as $row) {
                $total = $row->getAttribute('total');
                $counts[$row->infobrief_id][$row->status->value] = is_numeric($total) ? (int) $total : 0;
            }
        }

        return array_values(array_map(fn (Infobrief $item): array => $this->summary($item, $trips[$item->trip_id] ?? null, $counts[$item->id] ?? []), $list));
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Infobrief $infobrief): array
    {
        $summary = $this->rows([$infobrief])[0];
        $draft = $infobrief->status === InfobriefStatus::Draft;
        $resolved = $draft ? $this->resolver->resolve($infobrief) : null;
        $items = $resolved !== null
            ? array_map(fn (array $item): array => $item + ['sent_at' => null], $resolved['list'])
            : $this->stored($infobrief);

        return $summary + [
            'subject' => $infobrief->subject,
            'body_html' => $infobrief->body_html,
            'include_new' => $infobrief->include_new,
            'include_guardians' => $infobrief->include_guardians,
            'too_many' => $resolved['too_many'] ?? false,
            'recipient_counts' => $draft ? RecipientResolver::counts($items) : null,
            'recipients' => array_map(fn (array $item): array => [
                'name' => $item['name'], 'role' => $item['role']->value, 'status' => $item['status']->value,
                'status_label' => $item['status']->label(), 'note' => $item['note'], 'sent_at' => $item['sent_at'] ?? null,
            ], $items),
        ];
    }

    /**
     * @return list<array{name: string, role: RecipientRole, status: RecipientStatus, note: string, sent_at: string|null}>
     */
    public function stored(Infobrief $infobrief): array
    {
        $rows = InfobriefRecipient::query()->where('infobrief_id', $infobrief->id)->orderBy('created_at')->orderBy('id')->limit(RecipientResolver::MAX_BOOKINGS * 2)->get();
        $bookingIds = array_values(array_filter($rows->pluck('booking_id')->all(), is_string(...)));
        $personOfBooking = $this->bookings->personIds($bookingIds);
        $personOf = [];
        foreach ($rows as $row) {
            $personOf[$row->id] = $row->booking_id === null ? null : ($personOfBooking[$row->booking_id] ?? null);
        }
        $persons = $this->addresses->for(array_values(array_filter(array_unique($personOf))));

        return array_values($rows->map(function (InfobriefRecipient $row) use ($personOf, $persons): array {
            $person = isset($personOf[$row->id]) ? ($persons[$personOf[$row->id]] ?? null) : null;
            $name = $person === null ? 'Verwijderde deelnemer' : $person['name'];

            return ['name' => $row->role === RecipientRole::Guardian && $person !== null ? 'Ouder of voogd van '.$name : $name,
                'role' => $row->role, 'status' => $row->status, 'note' => $row->note, 'sent_at' => $row->sent_at?->toIso8601String()];
        })->all());
    }

    /**
     * @param  array<string, mixed>|null  $trip
     * @param  array<string, int>  $counts
     * @return array<string, mixed>
     */
    private function summary(Infobrief $infobrief, ?array $trip, array $counts): array
    {
        return [
            'id' => $infobrief->id,
            'trip_id' => $infobrief->trip_id,
            'trip_title' => $trip['title'] ?? '',
            'trip_code' => $trip['code'] ?? null,
            'departure_date' => $trip['departure_date'] ?? null,
            'title' => $infobrief->subject,
            'status' => $infobrief->status->value,
            'status_label' => $infobrief->status->label(),
            'counts' => [
                'sent' => $counts['verzonden'] ?? 0,
                'waiting' => ($counts['wachtrij'] ?? 0) + ($counts['bezig'] ?? 0),
                'failed' => $counts['mislukt'] ?? 0,
                'uncertain' => $counts['onzeker'] ?? 0,
                'skipped' => $counts['overgeslagen'] ?? 0,
            ],
            'send_started_at' => $infobrief->send_started_at?->toIso8601String(),
            'send_finished_at' => $infobrief->send_finished_at?->toIso8601String(),
            'updated_at' => $infobrief->updated_at->toIso8601String(),
        ];
    }
}
