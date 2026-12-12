<?php

namespace App\Domains\Bookings;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One line in the history of a booking: a status change (from → to) or a note (from = to).
 *
 * @property string $id
 * @property string $booking_id
 * @property BookingStatus|null $from_status
 * @property BookingStatus|null $to_status
 * @property string|null $actor_id
 * @property string $note
 * @property CarbonImmutable $created_at
 */
class BookingEvent extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    public const NOTE_MAX = 1000;

    protected $table = 'booking_events';

    /** @var list<string> */
    protected $fillable = ['from_status', 'to_status', 'actor_id', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => BookingStatus::class,
            'to_status' => BookingStatus::class,
            'created_at' => 'immutable_datetime',
        ];
    }
}
