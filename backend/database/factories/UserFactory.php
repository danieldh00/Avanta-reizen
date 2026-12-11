<?php

namespace Database\Factories;

use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Test users with example.com addresses.
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    /** Password of every factory user (tests only). */
    public const PASSWORD = 'correct-horse-battery-staple';

    private static ?string $passwordHash = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => strtolower(fake()->unique()->userName()).'@example.com',
            'email_verified_at' => now(),
            'password' => self::$passwordHash ??= Hash::make(self::PASSWORD),
        ];
    }

    /** A user with the given role. */
    public function role(Role $role): static
    {
        return $this->state(['role' => $role]);
    }
}
