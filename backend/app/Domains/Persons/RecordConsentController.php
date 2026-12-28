<?php

namespace App\Domains\Persons;

use App\Domains\Audit\AuditLog;
use App\Domains\Identity\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/deelnemers/{person}/toestemmingen: records an art. 9 consent the participant (or a parent) gave after the
 * booking, by phone, by mail, on paper or in person (right deelnemers.wijzigen). After that office may fill the block.
 * Office does not need the right to see the data itself, the same as with a withdrawal.
 */
class RecordConsentController
{
    /** Text version of a consent office wrote down: there was no form text. */
    public const TEXT_VERSION = 'vastgelegd door kantoor';

    public const VIA = ['telefoon', 'e-mail', 'schriftelijk', 'gesprek'];

    public function __invoke(Request $request, Person $person, AuditLog $audit): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($viewer instanceof User, 401);
        $today = CarbonImmutable::now('Europe/Amsterdam')->format('Y-m-d');
        /** @var array{kind: string, given_by: string, given_via: string, given_on: string} $input */
        $input = $request->validate([
            'kind' => ['required', Rule::in([ConsentKind::Religion->value, ConsentKind::Health->value])],
            'given_by' => ['required', 'in:deelnemer,ouder_voogd'],
            'given_via' => ['required', Rule::in(self::VIA)],
            'given_on' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before_or_equal:'.$today],
        ], ['given_on.before_or_equal' => 'De datum kan niet in de toekomst liggen.']);
        $kind = ConsentKind::from($input['kind']);
        $givenAt = $input['given_on'] === $today ? CarbonImmutable::now()
            : CarbonImmutable::parse($input['given_on'].' 12:00', 'Europe/Amsterdam')->utc();

        DB::transaction(function () use ($person, $input, $kind, $givenAt, $viewer, $audit): void {
            // The same lock as filling a block and withdrawing a consent.
            $locked = Person::query()->whereKey($person->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->anonymized_at !== null, 409, 'Deze deelnemer is gewist.');
            abort_if($locked->hasActiveConsent($kind), 409, 'Er is al een geldige toestemming voor deze gegevens.');
            if ($locked->consents()->where('kind', $kind->value)->where('withdrawn_at', '>=', $givenAt)->exists()) {
                throw ValidationException::withMessages(['given_on' => 'De toestemming is na deze datum ingetrokken. Leg een nieuwe toestemming vast.']);
            }
            if ($input['given_by'] === 'deelnemer' && $locked->isKnownMinorOn($input['given_on'])) {
                throw ValidationException::withMessages(['given_by' => 'Deze deelnemer is jonger dan '.Person::GUARDIAN_AGE.': een ouder of voogd geeft de toestemming.']);
            }
            $locked->consents()->create(['kind' => $kind->value, 'given_by' => $input['given_by'], 'given_via' => $input['given_via'],
                'text_version' => self::TEXT_VERSION, 'given_at' => $givenAt]);
            $locked->last_activity_at = now()->toImmutable();
            $locked->save();
            $audit->record('person.consent_recorded', $viewer->id, $locked, [
                'kind' => $kind->value, 'given_by' => $input['given_by'], 'via' => $input['given_via'],
            ]);
        });

        return response()->json(['data' => PersonPresenter::detail($person->refresh(), $viewer)]);
    }
}
