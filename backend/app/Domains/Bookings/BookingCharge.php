<?php

namespace App\Domains\Bookings;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * An expected amount on a booking, in cents (a discount is negative). Removing keeps the row with removed_at.
 *
 * @property string $id
 * @property string $booking_id
 * @property ChargeKind $kind
 * @property string $description
 * @property int $amount_cents
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $removed_at
 * @property string|null $removed_by
 */
class BookingCharge extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const DESCRIPTION_MAX = 200;

    protected $table = 'booking_charges';

    /** @var list<string> */
    protected $fillable = ['kind', 'description', 'amount_cents', 'created_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ChargeKind::class,
            'amount_cents' => 'integer',
            'created_at' => 'immutable_datetime',
            'removed_at' => 'immutable_datetime',
        ];
    }

    /**
     * The charges every new booking starts with: the trip price (when known), the SGR guarantee and, when paying a
     * deposit first, the booking fee.
     *
     * @return list<array{kind: ChargeKind, amount_cents: int}>
     */
    public static function initial(?int $priceCents, string $paymentChoice): array
    {
        $charges = [];
        if ($priceCents !== null && $priceCents > 0) {
            $charges[] = ['kind' => ChargeKind::TripPrice, 'amount_cents' => $priceCents];
        }
        $charges[] = ['kind' => ChargeKind::Guarantee, 'amount_cents' => ChargeKind::GUARANTEE_CENTS];
        if ($paymentChoice === 'aanbetaling') {
            $charges[] = ['kind' => ChargeKind::BookingFee, 'amount_cents' => ChargeKind::BOOKING_FEE_CENTS];
        }

        return $charges;
    }

    /**
     * What has to be paid first when paying a deposit: the deposit of the trip plus the booking fee and the SGR
     * guarantee, at most the total. 0 when the trip has no deposit, or no price yet (the total is only the fees):
     * office tells the traveller the amount, so the CRM
     * never asks for only the fees. The one rule for the confirmation mail, the booking panel and the payments.
     */
    public static function depositRequired(?int $depositCents, int $feeCents, int $totalCents): int
    {
        return ($depositCents ?? 0) <= 0 || $totalCents <= $feeCents ? 0 : max(min($totalCents, $depositCents + $feeCents), 0);
    }
}
