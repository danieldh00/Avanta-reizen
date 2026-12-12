<?php

namespace App\Domains\Contact;

use Illuminate\Console\Command;

/**
 * `contact:demo`: two made-up messages (addresses @example.com), one of them handled, for the e2e tests and a local
 * test environment. Refuses in production; running it twice adds nothing.
 */
class SeedDemoMessagesCommand extends Command
{
    protected $signature = 'contact:demo';

    protected $description = 'Maakt twee verzonnen berichten aan (alleen buiten productie)';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Niet in productie.');

            return self::FAILURE;
        }

        $created = 0;
        foreach (self::messages() as [$values, $handled]) {
            if (ContactMessage::query()->where('email', $values['email'])->exists()) {
                continue;
            }
            $message = ContactMessage::query()->create($values + ['consent_at' => now()]);
            if ($handled) {
                $message->forceFill(['status' => MessageStatus::Handled, 'handled_at' => now(), 'note' => 'Testdata'])->save();
            }
            $created++;
        }
        $this->line("Berichten aangemaakt: {$created}");

        return self::SUCCESS;
    }

    /**
     * @return list<array{0: array<string, string>, 1: bool}>
     */
    private static function messages(): array
    {
        return [
            [['name' => 'Tessa Testbericht', 'email' => 'test-bericht-tessa@example.com', 'phone' => '0612345678',
                'subject' => 'Vraag over de groepsgrootte', 'message' => "Hoeveel deelnemers gaan er gemiddeld mee?\nGroet, Tessa"], false],
            [['name' => 'Ruben Testbericht', 'email' => 'test-bericht-ruben@example.com',
                'subject' => 'Brochure', 'message' => 'Kan ik een brochure ontvangen?'], true],
        ];
    }
}
