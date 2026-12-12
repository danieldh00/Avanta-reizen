<?php

namespace App\Domains\Traveller;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A session of a traveller: the SHA-256 of the cookie token, never the token. `step_up_until` is the moment until
 * which a code by e-mail unlocks sensitive actions (export, change of password).
 *
 * @property string $id
 * @property string $token_hash
 * @property string $account_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $step_up_until
 */
class CustomerSession extends Model
{
    use HasUuids;

    protected $table = 'customer_sessions';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'step_up_until' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<CustomerAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(CustomerAccount::class, 'account_id');
    }

    public function hasStepUp(): bool
    {
        return $this->step_up_until !== null && $this->step_up_until->isFuture();
    }
}
