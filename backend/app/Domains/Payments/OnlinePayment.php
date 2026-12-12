<?php

namespace App\Domains\Payments;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One online payment started for a booking (see migration 0021).
 *
 * @property string $id
 * @property string $booking_id
 * @property string|null $provider_ref
 * @property string $kind
 * @property int $amount_cents
 * @property OnlinePaymentStatus $status
 * @property string $checkout_url
 * @property CarbonImmutable|null $paid_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class OnlinePayment extends Model
{
    use HasUuids;

    protected $table = 'online_payments';

    protected $fillable = ['booking_id', 'provider_ref', 'kind', 'amount_cents', 'status', 'checkout_url', 'paid_at'];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'status' => OnlinePaymentStatus::class,
            'paid_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
