<?php

namespace App\Domains\Payments;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One payment reminder to a traveller (migration 0090). Never holds the address or the text of the mail.
 *
 * @property string $id
 * @property string $booking_id
 * @property string $kind
 * @property string $trigger
 * @property string|null $created_by
 * @property CarbonImmutable $created_at
 */
class PaymentReminder extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'payment_reminders';

    protected $fillable = ['booking_id', 'kind', 'trigger', 'created_by'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }
}
