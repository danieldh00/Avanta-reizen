<?php

namespace App\Domains\Infobrief;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The mailing to the participants of one departure. Only a draft changes; once queued the content is fixed. The trip
 * is read through TripDirectory.
 *
 * @property string $id
 * @property string $trip_id
 * @property string $subject
 * @property string $body_html
 * @property bool $include_new
 * @property bool $include_guardians
 * @property InfobriefStatus $status
 * @property string|null $created_by
 * @property string|null $updated_by
 * @property string|null $sent_by
 * @property CarbonImmutable|null $send_started_at
 * @property CarbonImmutable|null $send_finished_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Infobrief extends Model
{
    use HasUuids;

    public const SUBJECT_MAX = 200;

    public const BODY_MAX = 100_000;

    protected $table = 'infobrieven';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'concept', 'subject' => '', 'body_html' => '', 'include_new' => false, 'include_guardians' => true];

    /** @var list<string> */
    protected $fillable = ['subject', 'body_html', 'include_new', 'include_guardians'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'include_new' => 'boolean',
            'include_guardians' => 'boolean',
            'status' => InfobriefStatus::class,
            'send_started_at' => 'immutable_datetime',
            'send_finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<InfobriefRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(InfobriefRecipient::class);
    }
}
