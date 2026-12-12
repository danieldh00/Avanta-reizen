<?php

namespace App\Domains\Identity;

use App\Domains\Audit\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * user:admin-access <email>: gives an administrator (back) access to the new CRM, from the fixed server task
 * `nieuw-crm-beheerder` (deploy/apps01/servertaken.sh) — never as a loose command. A new address becomes a user with
 * the role beheerder; an existing user becomes beheerder again and is unblocked. Either way the user gets a generated
 * temporary password (shown once in this terminal, never logged), two-factor authentication is switched off and every
 * session ends. The user sets an own password under Mijn account. Audited as `user.admin_access`.
 */
class AdminAccessCommand extends Command
{
    protected $signature = 'user:admin-access {email : E-mail address of the administrator}';

    protected $description = 'Give an administrator (back) access with a temporary password';

    public function handle(AuditLog $audit, UserSessions $sessions): int
    {
        $email = mb_strtolower(trim($this->argument('email')));
        if (Validator::make(['email' => $email], ['email' => ['required', 'email:rfc,strict', 'max:254']])->fails()) {
            $this->error('Geef een geldig e-mailadres.');

            return self::FAILURE;
        }

        $password = Str::password(20, symbols: false);
        $user = DB::transaction(function () use ($email, $password, $audit): User {
            $user = User::query()->where('email', $email)->first();
            $created = $user === null;
            $user ??= new User(['email' => $email, 'name' => Str::before($email, '@')]);
            $user->password = $password;
            $user->role = Role::Administrator;
            $user->blocked_at = null;
            $user->email_verified_at ??= CarbonImmutable::now();
            $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
            $user->save();
            $audit->record('user.admin_access', null, $user, ['created' => $created]);

            return $user;
        });
        $sessions->end($user);

        $this->info("Beheerder {$email} kan inloggen op /inloggen met dit tijdelijke wachtwoord:");
        $this->line($password);
        $this->info('Kies daarna meteen een eigen wachtwoord onder Mijn account. Tweestapsverificatie staat uit.');

        return self::SUCCESS;
    }
}
