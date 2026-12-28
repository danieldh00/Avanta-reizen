<?php

namespace App\Domains\Traveller;

use App\Domains\Persons\Person;
use Carbon\CarbonImmutable;

/**
 * The sheet "Reizigersaccount" of the inspection export: the account with the e-mail address of the person, if any.
 */
final class TravellerInspectionSheet
{
    /**
     * @return list<list<string>>
     */
    public function rows(Person $person): array
    {
        $header = ['Gegeven', 'Waarde'];
        $account = $person->email === '' ? null : CustomerAccount::query()->where('email', mb_strtolower($person->email))->first();
        if ($account === null) {
            return [$header, ['Reizigersaccount', 'Geen account met dit e-mailadres']];
        }
        $local = fn (?CarbonImmutable $moment): string => $moment?->setTimezone('Europe/Amsterdam')->format('d-m-Y H:i') ?? 'nog niet';

        return [
            $header,
            ['Reizigersaccount', $account->email],
            ['Aangemaakt', $local($account->created_at)],
            ['Bevestigd', $local($account->verified_at)],
            ['Laatst ingelogd', $local($account->last_login_at)],
            ['Wachtwoord gewijzigd', $local($account->password_changed_at)],
        ];
    }
}
