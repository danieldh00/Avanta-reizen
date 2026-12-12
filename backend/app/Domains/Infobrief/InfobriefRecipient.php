<?php

namespace App\Domains\Infobrief;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One recipient of an infobrief: a booking and a role, never an address (looked up when the mail is sent).
 *
 * @property string $id
 * @property string $infobrief_id
 * @property string|null $booking_id
 * @property RecipientRole $role
 * @property RecipientStatus $status
 * @property string $note
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class InfobriefRecipient extends Model
{
    use HasUuids;

    protected $table = 'infobrief_recipients';

    /** @var array<string, mixed> */
    protected $attributes = ['note' => ''];

    /** @var list<string> */
    protected $fillable = ['booking_id', 'role', 'status', 'note'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => RecipientRole::class,
            'status' => RecipientStatus::class,
            'sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
