<?php

namespace App\Domains\Bookings;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A booking of one person for one trip (departure). The person and the trip are read through their directories
 * (PersonDirectory, TripDirectory), never through their models.
 *
 * @property string $id
 * @property string $reference
 * @property string $trip_id
 * @property string $person_id
 * @property BookingStatus $status
 * @property BookingSource $source
 * @property string $travel_with
 * @property bool $earlier_trip
 * @property bool $credit_card
 * @property bool $driver_interest
 * @property bool $driver_before
 * @property string $driver_when
 * @property string $payment_choice
 * @property int|null $price_cents
 * @property int|null $deposit_cents
 * @property CarbonImmutable $consent_at
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string $cancel_reason
 * @property CarbonImmutable|null $status_changed_at
 * @property CarbonImmutable|null $anonymized_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Booking extends Model
{
    use HasUuids;

    /** The answers of the form that belong to the booking, not to the person. */
    public const ANSWER_FIELDS = ['travel_with', 'earlier_trip', 'credit_card', 'driver_interest', 'driver_before', 'driver_when'];

    protected $table = 'bookings';

    /** @var list<string> */
    protected $fillable = [
        'reference', 'trip_id', 'person_id', 'status', 'source', 'travel_with', 'earlier_trip', 'credit_card',
        'driver_interest', 'driver_before', 'driver_when', 'payment_choice', 'price_cents', 'deposit_cents', 'consent_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BookingStatus::class,
            'source' => BookingSource::class,
            'earlier_trip' => 'boolean',
            'credit_card' => 'boolean',
            'driver_interest' => 'boolean',
            'driver_before' => 'boolean',
            'price_cents' => 'integer',
            'deposit_cents' => 'integer',
            'consent_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'status_changed_at' => 'immutable_datetime',
            'anonymized_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<BookingEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(BookingEvent::class);
    }

    /**
     * @return HasMany<BookingCharge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(BookingCharge::class);
    }
}
