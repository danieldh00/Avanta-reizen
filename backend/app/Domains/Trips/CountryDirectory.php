<?php

namespace App\Domains\Trips;

/**
 * Read-only overview of the destinations (countries) for other domains: only the id and the name, sorted by name.
 * The photo library uses it to offer the countries without the right "reizen".
 */
final class CountryDirectory
{
    /**
     * All destinations as id and name, sorted by name.
     *
     * @return list<array{id: string, name: string}>
     */
    public function all(): array
    {
        $countries = TripCategory::query()
            ->where('kind', CategoryKind::Destination->value)
            ->orderBy('name')
            ->get(['id', 'name']);

        return array_values($countries->map(fn (TripCategory $country): array => ['id' => $country->id, 'name' => $country->name])->all());
    }
}
