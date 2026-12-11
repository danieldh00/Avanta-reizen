<?php

namespace App\Domains\Persons;

use Illuminate\Support\Facades\DB;

/**
 * Finds or creates the person for a public form (booking, later the traveller account). A public form never
 * overwrites a known person: with the same match key only empty fields are filled. When a filled field differs, or
 * only the e-mail address matches, a new person is created with duplicate_of set, and office decides (merge, 2.B2).
 */
final class PersonRegistry
{
    /** Advisory lock around find-or-create, against two simultaneous bookings creating the same person twice. */
    private const LOCK = 727010;

    /** Compare at most this many persons with the same match key. */
    private const MAX_CANDIDATES = 20;

    public function __construct(private readonly PersonMatchKey $matchKey) {}

    /**
     * @param  array<string, string>  $plain  readable fields (Person::PLAIN_FIELDS)
     * @param  array<string, array<string, string>>  $blocks  block column => fields
     */
    public function register(array $plain, array $blocks): Person
    {
        return DB::transaction(function () use ($plain, $blocks): Person {
            DB::select('SELECT pg_advisory_xact_lock(?)', [self::LOCK]);
            $incoming = $this->build($plain, $blocks);
            $keys = $this->matchKey->candidates($incoming->email, $incoming->birthDate());

            $candidates = Person::query()->whereIn('match_key', $keys)->whereNull('anonymized_at')
                ->orderBy('created_at')->limit(self::MAX_CANDIDATES)->get();
            foreach ($candidates as $existing) {
                if ($this->fillEmpty($existing, $incoming)) {
                    $existing->last_activity_at = now()->toImmutable();
                    $existing->save();

                    return $existing;
                }
            }

            $sameAddress = Person::query()->select(['id'])->whereRaw('lower(email) = ?', [$incoming->email])->whereNull('anonymized_at')
                ->orderBy('created_at')->first();
            $incoming->duplicate_of = $candidates->first()->id ?? $sameAddress?->id;
            $incoming->save();

            return $incoming;
        });
    }

    /**
     * @param  array<string, string>  $plain
     * @param  array<string, array<string, string>>  $blocks
     */
    private function build(array $plain, array $blocks): Person
    {
        $person = new Person;
        foreach (Person::PLAIN_FIELDS as $name) {
            $person->setAttribute($name, trim($plain[$name] ?? ''));
        }
        $person->email = mb_strtolower($person->email);
        foreach (PersonBlock::cases() as $block) {
            $person->setBlock($block, $blocks[$block->value] ?? []);
        }

        return $person;
    }

    /**
     * Fills the empty fields of an existing person; false (and nothing changed) when a filled field differs.
     */
    private function fillEmpty(Person $existing, Person $incoming): bool
    {
        $plain = [];
        foreach (Person::PLAIN_FIELDS as $name) {
            $merged = self::merge(self::text($existing->getAttribute($name)), self::text($incoming->getAttribute($name)));
            if ($merged === null) {
                return false;
            }
            $plain[$name] = $merged;
        }
        $blocks = [];
        foreach (PersonBlock::cases() as $block) {
            $current = $existing->block($block);
            $next = $incoming->block($block);
            $fields = [];
            foreach ($block->fields() as $name) {
                $merged = self::merge($current[$name] ?? '', $next[$name] ?? '');
                if ($merged === null) {
                    return false;
                }
                $fields[$name] = $merged;
            }
            $blocks[$block->value] = $fields;
        }

        $existing->fill($plain);
        foreach (PersonBlock::cases() as $block) {
            // Only re-seal a block that gains a field (order does not matter, hence the loose comparison).
            if (array_filter($blocks[$block->value], fn (string $value): bool => $value !== '') != $existing->block($block)) {
                $existing->setBlock($block, $blocks[$block->value]);
            }
        }

        return true;
    }

    /** The filled value of the two, or null when both are filled and differ (case and spaces ignored). */
    private static function merge(string $current, string $next): ?string
    {
        if ($current !== '' && $next !== '' && self::comparable($current) !== self::comparable($next)) {
            return null;
        }

        return $current !== '' ? $current : $next;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function comparable(string $value): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($value)));
    }
}
