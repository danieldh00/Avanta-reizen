<?php

namespace App\Domains\Identity;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Creates a user from the command line (first administrator, test environments). There is no registration in the
 * SPA. The password is asked without echo, or read from standard input with --password-stdin, never as an argument
 * (it would end up in the shell history and the process list).
 */
class CreateUserCommand extends Command
{
    protected $signature = 'user:create {email : E-mail address (stored in lower case)} {--name= : Display name} {--password-stdin : Read the password from standard input} {--role= : Role (beheerder, kantoor, reisleider, boekhouding, redacteur); empty means no rights}';

    protected $description = 'Create a user (password at least 12 characters, not in known data breaches)';

    public function handle(): int
    {
        $email = mb_strtolower($this->stringArgument('email'));
        $name = $this->option('name');
        $password = $this->option('password-stdin') ? trim((string) fgets(STDIN)) : $this->secret('Wachtwoord');
        $password = is_string($password) ? $password : '';

        $role = $this->option('role');
        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password, 'role' => $role],
            [
                'role' => ['nullable', Rule::enum(Role::class)],
                'email' => ['required', 'email', 'max:254', 'unique:users,email'],
                'name' => ['required', 'string', 'max:200'],
                'password' => ['required', Password::min(12)->uncompromised()],
            ],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = User::create([
            'email' => $email,
            'name' => $name,
            'password' => $password,
            'role' => is_string($role) && $role !== '' ? Role::from($role) : null,
        ]);
        $this->info("Gebruiker aangemaakt: {$user->id}");

        return self::SUCCESS;
    }

    private function stringArgument(string $key): string
    {
        $value = $this->argument($key);

        return is_string($value) ? $value : '';
    }
}
