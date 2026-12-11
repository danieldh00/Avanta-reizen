<?php

namespace App\Domains\Identity;

use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A user of the CRM, Beheer or the traveller account.
 *
 * @property string $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property CarbonImmutable|null $email_verified_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /** @var list<string> */
    protected $fillable = ['name', 'email', 'password'];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token'];

    /**
     * Rights of the user. Roles and rights follow in phase 1; until then nobody has rights.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return [];
    }

    /**
     * Whether "Ingelogd blijven" is allowed: only for users without rights on special personal data (gegevens.*),
     * see docs/adr/0007.
     */
    public function mayStayLoggedIn(): bool
    {
        foreach ($this->permissions() as $permission) {
            if (str_starts_with($permission, 'gegevens.')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
