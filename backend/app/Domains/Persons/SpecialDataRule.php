<?php

namespace App\Domains\Persons;

use App\Domains\Retention\RecordPurger;
use App\Domains\Retention\RetentionRule;
use App\Support\Vault\VaultException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Special and passport data some months after the latest trip (`retention_special_months`): every sealed block is
 * emptied, of the identity block only the birth date stays (needed to recognise the same person). An identity block
 * that cannot be opened (another master key) stays as it is and counts as failed, the other blocks go anyway.
 */
final class SpecialDataRule implements RetentionRule
{
    public function __construct(private readonly PersonTerms $terms, private readonly RecordPurger $purger) {}

    public function key(): string
    {
        return 'persons_special';
    }

    public function label(): string
    {
        return 'Bijzondere en paspoortgegevens van deelnemers na de reis';
    }

    public function count(CarbonImmutable $now): int
    {
        return $this->purger->count($this->candidates($now));
    }

    public function purge(CarbonImmutable $now): int
    {
        return $this->purger->purge($this->key(), 'persons', $this->candidates($now), $this->wipe(...));
    }

    public function alwaysRuns(): bool
    {
        return false;
    }

    private function candidates(CarbonImmutable $now): Builder
    {
        return $this->terms->past('retention_special_months', $now)->select('p.id')->whereNull('p.blocks_purged_at')
            ->where(function (Builder $query): void {
                foreach (PersonBlock::cases() as $block) {
                    $query->orWhereNotNull('p.'.$block->value);
                }
            });
    }

    private function wipe(string $id): bool
    {
        $person = Person::query()->findOrFail($id);
        $complete = true;
        foreach (PersonBlock::cases() as $block) {
            if ($block !== PersonBlock::Identity) {
                $person->setBlock($block, []);

                continue;
            }
            try {
                $birthDate = $person->birthDate();
                if ($person->block($block) !== array_filter(['birth_date' => $birthDate])) {
                    $person->setBlock($block, ['birth_date' => $birthDate]);
                }
            } catch (VaultException) {
                logger()->error('Retention: the identity block of a person could not be opened.', ['person' => $id]);
                $complete = false;
            }
        }
        $person->save();
        if ($complete) {
            // After the save: a changed block clears the mark (Person::booted).
            Person::query()->whereKey($id)->toBase()->update(['blocks_purged_at' => now()]);
        }

        return $complete;
    }
}
