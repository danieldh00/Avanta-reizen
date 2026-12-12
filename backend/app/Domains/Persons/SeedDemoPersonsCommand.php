<?php

namespace App\Domains\Persons;

use Illuminate\Console\Command;

/**
 * `persons:demo`: a few made-up participants (addresses @example.com) with sealed blocks and consents, for the e2e
 * tests and a local test environment. Refuses in production; running it twice adds nothing.
 */
class SeedDemoPersonsCommand extends Command
{
    protected $signature = 'persons:demo';

    protected $description = 'Maakt een paar verzonnen deelnemers aan (alleen buiten productie)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Niet in productie.');

            return self::FAILURE;
        }

        $created = 0;
        foreach (self::people() as [$plain, $blocks, $consents]) {
            if (Person::query()->where('email', $plain['email'])->exists()) {
                continue;
            }
            $person = new Person($plain);
            foreach ($blocks as $column => $fields) {
                $person->setBlock(PersonBlock::from($column), $fields);
            }
            $person->save();
            foreach ($consents as $kind) {
                $person->consents()->create(['kind' => $kind->value, 'given_by' => 'deelnemer', 'text_version' => 'testdata']);
            }
            $created++;
        }
        $this->line("Deelnemers aangemaakt: {$created}");

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: array<string, string>, 1: array<string, array<string, string>>, 2: list<ConsentKind>}>
     */
    private static function people(): array
    {
        return [
            [
                ['gender' => 'vrouw', 'first_names' => 'Johanna Maria', 'call_name' => 'Anne', 'last_name' => 'Testdeelnemer', 'email' => 'test-anne@example.com', 'mobile' => '0612345678', 'street' => 'Kerkstraat 1', 'postal_code' => '8011 AB', 'city' => 'Zwolle', 'occupation' => 'Verpleegkundige'],
                ['identity_data' => ['birth_date' => '2001-02-03', 'nationality' => 'Nederlandse', 'document_type' => 'paspoort'], 'health_data' => ['particulars' => 'Notenallergie'], 'emergency_data' => ['emergency_phone' => '0201234567']],
                [ConsentKind::Terms, ConsentKind::Health],
            ],
            [
                ['gender' => 'man', 'first_names' => 'Pieter', 'last_name' => 'Proefpersoon', 'email' => 'test-pieter@example.com', 'mobile' => '0687654321', 'city' => 'Ede'],
                ['identity_data' => ['birth_date' => '1998-07-14']],
                [ConsentKind::Terms],
            ],
            [
                ['gender' => 'man', 'first_names' => 'Pieter', 'last_name' => 'Proefpersoon', 'email' => 'test-pieter-2@example.com', 'city' => 'Ede'],
                [],
                [ConsentKind::Terms],
            ],
        ];
    }
}
