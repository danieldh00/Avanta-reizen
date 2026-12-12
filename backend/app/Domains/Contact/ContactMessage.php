<?php

namespace App\Domains\Contact;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A message from the contact form (table contact_messages, migration 0019). The trip and the user who handled it are
 * ids of other domains, read through TripDirectory and UserDirectory.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $phone
 * @property string $subject
 * @property string $message
 * @property string|null $trip_id
 * @property MessageStatus $status
 * @property CarbonImmutable $consent_at
 * @property CarbonImmutable|null $handled_at
 * @property string|null $handled_by
 * @property string $note
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class ContactMessage extends Model
{
    use HasUuids;

    /** Longest note when handling a message. */
    public const NOTE_MAX = 1000;

    protected $table = 'contact_messages';

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'phone', 'subject', 'message', 'trip_id', 'consent_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['phone' => '', 'subject' => '', 'status' => 'nieuw', 'note' => ''];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => MessageStatus::class,
            'consent_at' => 'immutable_datetime',
            'handled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
