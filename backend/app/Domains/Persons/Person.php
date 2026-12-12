<?php

namespace App\Domains\Persons;

use App\Support\Vault\SealedJson;
use Carbon\CarbonImmutable;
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
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        $casts = [
            'anonymized_at' => 'immutable_datetime',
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
