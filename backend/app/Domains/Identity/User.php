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
 * @property Role|null $role
 * @property CarbonImmutable|null $blocked_at
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable $created_at
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /** @var list<string> */
    // `role` is not fillable on purpose: a role is only set explicitly by code that checked the right (user:create,
    // later user management with the `gebruikers` right), never from request input.
    protected $fillable = ['name', 'email', 'password'];

    /** @var list<string> */
    protected $hidden = ['password', 'remember_token'];

    /**
     * Rights of the user, from the role. Without a role there are none.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return $this->role?->permissions() ?? [];
    }

    /** Whether the user has the right, possibly limited to their own departures (see Role::isTripScoped). */
    public function hasPermission(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Whether the user has the right for all records, not only for their own departures. Use this on every screen or
     * query that does not filter on the user's departures itself.
     */
    public function hasGlobalPermission(Permission $permission): bool
    {
        return $this->hasPermission($permission) && ! ($this->role?->isTripScoped() ?? false);
    }

    /** A blocked user cannot log in; blocking also ends the user's sessions (UserManager::block). */
    public function isBlocked(): bool
    {
        return $this->blocked_at !== null;
    }

    /**
     * The account is not in use yet: the invitation was never accepted (that sets email_verified_at) and the user
     * never logged in. Only then may a new invitation be sent.
     */
    public function hasPendingInvite(): bool
    {
        return $this->email_verified_at === null && $this->last_login_at === null;
    }

    /**
     * Whether "Ingelogd blijven" is allowed: only for users without rights on special personal data (gegevens.*),
     * see docs/adr/0007.
     */
    public function mayStayLoggedIn(): bool
    {
        foreach ($this->permissions() as $permission) {
            if ($permission->isSpecialData()) {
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
            'role' => Role::class,
            'blocked_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
        ];
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
