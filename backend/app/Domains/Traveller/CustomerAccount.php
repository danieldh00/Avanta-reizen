<?php

namespace App\Domains\Traveller;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A traveller account: a confirmed e-mail address and a password, apart from the staff of the CRM. The reizen of the
 * account are the bookings with this address; the account holds no personal data besides the address.
 *
 * @property string $id
 * @property string $email always lower case
 * @property string $password
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable|null $password_changed_at
 * @property CarbonImmutable $created_at
 */
class CustomerAccount extends Authenticatable
{
    use HasUuids, Notifiable;

    protected $table = 'customer_accounts';

    /** @var list<string> */
    protected $fillable = ['email', 'password'];

    /** @var list<string> */
    protected $hidden = ['password'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'verified_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'password_changed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function routeNotificationForMail(): string
    {
        return $this->email;
    }
}
