<?php

namespace App\Domains\Payments;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A payment received for a booking. Never changed or removed: a mistake gets a correction line.
 *
 * @property string $id
 * @property string $booking_id
 * @property int $amount_cents
 * @property PaymentMethod $method
 * @property CarbonImmutable $received_on
 * @property string $note
 * @property string|null $provider_ref
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 */
class Payment extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const NOTE_MAX = 500;

    protected $table = 'payments';

    protected $fillable = ['booking_id', 'amount_cents', 'method', 'received_on', 'note', 'provider_ref', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'method' => PaymentMethod::class,
            'received_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
        ];
    }
}
