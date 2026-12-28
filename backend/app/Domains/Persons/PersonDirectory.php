<?php

namespace App\Domains\Persons;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Read-only access to persons for other domains (bookings, payments): chosen readable fields only, never sealed data
 * and never the model.
 */
final class PersonDirectory
{
    public function __construct(private readonly PersonTerms $terms) {}

    /**
     * Short descriptions of the given persons, keyed by id; an unknown id is left out.
     *
     * @param  list<string>  $ids
     * @return array<string, array{id: string, name: string, email: string, mobile: string, city: string, anonymized: bool}>
     */
    public function summariesFor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $summaries = [];
        $persons = Person::query()->whereKey(array_values(array_unique($ids)))
            ->get(['id', 'first_names', 'call_name', 'last_name', 'email', 'mobile', 'city', 'anonymized_at']);
        foreach ($persons as $person) {
            $summaries[$person->id] = [
                'id' => $person->id,
                'name' => $person->displayName(),
                'email' => $person->email,
                'mobile' => $person->mobile,
                'city' => $person->city,
                'anonymized' => $person->anonymized_at !== null,
            ];
        }

        return $summaries;
    }

    /**
     * Limits a query of another domain to rows whose person matches the search (name, e-mail address or city), in
     * one query with a subselect: never a list of ids in memory.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function whereMatches(Builder $query, string $column, string $search): Builder
    {
        // The same search as Deelnemers (ListPersonsController): every word must occur.
        $persons = Person::query()->select('id');
        $terms = array_slice(preg_split('/\s+/u', mb_strtolower(trim($search)), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
        foreach ($terms as $term) {
            $persons->whereRaw(
                "lower(last_name || ' ' || first_names || ' ' || call_name || ' ' || email || ' ' || city) LIKE ?",
                ['%'.addcslashes($term, '%_\\').'%'],
            );
        }

        return $query->whereIn($column, $persons);
    }

    /**
     * Limits a query of another domain to rows whose person has this e-mail address and name (case-insensitive): to
     * spot a booking that was entered twice.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function whereIdentity(Builder $query, string $column, string $email, string $firstNames, string $lastName): Builder
    {
        return $query->whereIn($column, Person::query()->select('id')
            ->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])
            ->whereRaw('lower(first_names) = ?', [mb_strtolower(trim($firstNames))])
            ->whereRaw('lower(last_name) = ?', [mb_strtolower(trim($lastName))]));
    }

    /** The number of persons marked as a possible duplicate (for the overview). */
    public function duplicateCount(): int
    {
        return Person::query()->whereNotNull('duplicate_of')->count();
    }

    /**
     * The persons with this e-mail address (any case), not erased: whose bookings a traveller account shows.
     *
     * @return list<string>
     */
    public function idsWithEmail(string $email): array
    {
        $ids = [];
        foreach (Person::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->whereNull('anonymized_at')->get(['id']) as $person) {
            $ids[] = $person->id;
        }

        return $ids;
    }

    /**
     * Subquery with the e-mail addresses (lower case) of persons still within the retention term for persons: their
     * traveller account stays.
     */
    public function emailsWithinTerm(CarbonImmutable $now): QueryBuilder
    {
        return $this->terms->within('retention_person_months', $now)->selectRaw('lower(p.email)');
    }
}
