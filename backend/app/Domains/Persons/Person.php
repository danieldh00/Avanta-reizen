<?php

namespace App\Domains\Persons;

use App\Support\Vault\SealedJson;
use App\Support\Vault\VaultException;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A participant: name, address and contact readable, special and identity data sealed per block (PersonBlock).
 * The match key follows the e-mail address and the birth date on every save. Other domains read a person through
 * PersonDirectory, never through this model.
 *
 * @property string $id
 * @property string $gender
 * @property string $first_names
 * @property string $call_name
 * @property string $last_name
 * @property string $email
 * @property string $mobile
 * @property string $phone
 * @property string $street
 * @property string $postal_code
 * @property string $city
 * @property string $occupation
 * @property string $match_key
 * @property array<string, mixed>|null $identity_data
 * @property array<string, mixed>|null $special_data
 * @property array<string, mixed>|null $health_data
 * @property array<string, mixed>|null $emergency_data
 * @property array<string, mixed>|null $guardian_data
 * @property string|null $duplicate_of
 * @property CarbonImmutable|null $anonymized_at
 * @property CarbonImmutable|null $blocks_purged_at when the retention round wiped the blocks
 * @property CarbonImmutable $last_activity_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Person extends Model
{
    use HasUuids;

    /** Readable fields (name, address, contact), in form order. */
    public const PLAIN_FIELDS = [
        'gender', 'first_names', 'call_name', 'last_name', 'email', 'mobile', 'phone', 'street', 'postal_code', 'city',
        'occupation',
    ];

    /** Below this age a parent or guardian gives the consent and is informed; from this age their data is not kept. */
    public const GUARDIAN_AGE = 16;

    protected $table = 'persons';

    /** @var list<string> */
    protected $fillable = self::PLAIN_FIELDS;

    /** @var array<string, mixed> */
    protected $attributes = [
        'gender' => '', 'call_name' => '', 'mobile' => '', 'phone' => '', 'street' => '', 'postal_code' => '',
        'city' => '', 'occupation' => '',
    ];

    protected static function booted(): void
    {
        static::saving(function (Person $person): void {
            $person->email = mb_strtolower(trim($person->email));
            $person->postal_code = mb_strtoupper(trim($person->postal_code));
            if (! $person->exists || $person->isDirty(['email', PersonBlock::Identity->value])) {
                $person->match_key = app(PersonMatchKey::class)->for($person->email, $person->birthDate());
            }
            // A block that changed is new data: the retention round looks at this person again.
            if ($person->isDirty(array_map(fn (PersonBlock $block): string => $block->value, PersonBlock::cases()))) {
                $person->blocks_purged_at = null;
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        $casts = [
            'anonymized_at' => 'immutable_datetime',
            'blocks_purged_at' => 'immutable_datetime',
            'last_activity_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
        foreach (PersonBlock::cases() as $block) {
            $casts[$block->value] = SealedJson::class;
        }

        return $casts;
    }

    /**
     * The opened fields of one block ([] when empty). Never log or audit the result.
     *
     * @return array<string, string>
     */
    public function block(PersonBlock $block): array
    {
        $values = $this->getAttribute($block->value);
        $fields = [];
        foreach (is_array($values) ? $values : [] as $name => $value) {
            if (is_string($value) && $value !== '') {
                $fields[(string) $name] = $value;
            }
        }

        return $fields;
    }

    /**
     * Replaces one block; empty fields are left out, an empty block becomes null.
     *
     * @param  array<string, string|null>  $fields
     */
    public function setBlock(PersonBlock $block, array $fields): void
    {
        $filled = [];
        foreach ($block->fields() as $name) {
            $value = trim((string) ($fields[$name] ?? ''));
            if ($value !== '') {
                $filled[$name] = $value;
            }
        }
        $this->setAttribute($block->value, $filled === [] ? null : $filled);
    }

    /** One readable field (PLAIN_FIELDS) as text, '' when empty. */
    public function plain(string $name): string
    {
        $value = $this->getAttribute($name);

        return is_string($value) ? $value : '';
    }

    /** Whether a block holds data, without opening it. */
    public function hasBlock(PersonBlock $block): bool
    {
        return is_string($this->getAttributes()[$block->value] ?? null);
    }

    public function birthDate(): string
    {
        return $this->block(PersonBlock::Identity)['birth_date'] ?? '';
    }

    /**
     * Whether the participant is under the guardian age on a day (Y-m-d). True as well when the birth date is unknown or
     * cannot be opened: a parent is never left out by mistake.
     */
    public function needsGuardianOn(string $day): bool
    {
        try {
            $birth = CarbonImmutable::createFromFormat('!Y-m-d', $this->birthDate());
        } catch (VaultException|InvalidFormatException) {
            return true;
        }

        return $birth === null || $birth->addYears(self::GUARDIAN_AGE)->format('Y-m-d') > $day;
    }

    /** Whether the birth date is known and the participant is under the guardian age on a day (Y-m-d). */
    public function isKnownMinorOn(string $day): bool
    {
        try {
            return $this->birthDate() !== '' && $this->needsGuardianOn($day);
        } catch (VaultException) {
            return false;
        }
    }

    public function displayName(): string
    {
        $first = $this->call_name !== '' ? $this->call_name : $this->first_names;

        return trim($first.' '.$this->last_name);
    }

    /**
     * @return HasMany<Consent, $this>
     */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class);
    }

    /** Whether there is an active consent of this kind. */
    public function hasActiveConsent(ConsentKind $kind): bool
    {
        return $this->consents()->where('kind', $kind->value)->whereNull('withdrawn_at')->exists();
    }
}
