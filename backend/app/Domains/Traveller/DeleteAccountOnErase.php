<?php

namespace App\Domains\Traveller;

use App\Domains\Persons\PersonDirectory;
use App\Domains\Persons\PersonErased;

/**
 * Listener: when a person is erased on request, the traveller account with the same e-mail address goes, with its
 * sessions and links. Not when another known person uses that address (a family), and not in the retention round:
 * there UnusedAccountsRule decides, so an account that is still used stays.
 */
final class DeleteAccountOnErase
{
    public function __construct(private readonly PersonDirectory $persons) {}

    public function handle(PersonErased $event): void
    {
        $email = mb_strtolower(trim($event->formerEmail));
        if (! $event->onRequest || $email === '' || $this->persons->idsWithEmail($email) !== []) {
            return;
        }
        CustomerAccount::query()->where('email', $email)->toBase()->delete();
    }
}
