<?php

namespace App\Domains\Persons;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A consent of a person, with the version of the text that was agreed to. Never deleted while the person exists:
 * withdrawing sets withdrawn_at (proof under GDPR art. 7(1)).
 *
 * @property string $id
 * @property string $person_id
 * @property string|null $booking_id
 * @property ConsentKind $kind
 * @property string $given_by deelnemer or ouder_voogd
 * @property string $text_version
 * @property string $given_via how it reached office (telefoon, e-mail, schriftelijk, gesprek), '' = the booking form
 * @property CarbonImmutable $given_at
 * @property CarbonImmutable|null $withdrawn_at
 */
class Consent extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['kind', 'given_by', 'text_version', 'booking_id', 'given_at', 'given_via'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ConsentKind::class,
            'given_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Person, $this>
     */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
