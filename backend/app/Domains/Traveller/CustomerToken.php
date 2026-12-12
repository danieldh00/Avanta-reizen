<?php

namespace App\Domains\Traveller;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A one-time link (confirm, reset) or code, only as a hash. A `melding` is a mail without a usable link: it exists
 * only to count against the limit per hour, so nobody can use up the reset quota of the owner.
 *
 * @property string $id
 * @property string $token_hash
 * @property string $account_id
 * @property string $purpose
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property int $attempts
 * @property CarbonImmutable $created_at
 */
class CustomerToken extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'customer_tokens';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
