<?php

namespace App\Domains\NodeTransfer;

use App\Domains\Audit\AuditLog;
use App\Domains\Guides\Guide;
use App\Domains\Identity\LegacyScrypt;
use App\Domains\Identity\Role;
use App\Domains\Identity\User;
use App\Domains\Identity\UserSessions;
use App\Domains\Settings\SettingRestore;
use App\Domains\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Takes the users and settings of the previous CRM over one to one (docs/adr/0011): the same addresses, names and
 * roles, the same passwords (the old scrypt hash is kept and replaced by bcrypt at the first login, see
 * LegacyScryptHasher), the same two-factor secret (so the authenticator app keeps working) and the same stored
 * settings. Running it again is safe: a user that already exists here and a setting that was chosen here are left alone
 * unless `$overwrite` is set; a trip leader who still lacks a guide profile is linked to it. Overwriting never lifts a
 * block and never removes two-factor that was set up here.
 *
 * Not taken over, and so reported rather than hidden: the recovery codes of two-factor (the previous CRM only kept a
 * hash of each, so they cannot be shown again; a user makes new ones under Mijn account) and every session (everyone
 * logs in once more).
 */
final class NodeAccountImporter
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly AuditLog $audit,
        private readonly UserSessions $sessions,
    ) {}

    /**
     * @param  bool  $apply  false for a dry run: the same decisions and counts, nothing written
     */
    public function run(NodePayload $payload, bool $apply, bool $overwrite): NodeTransferReport
    {
        $report = new NodeTransferReport;
        $report->rejected = $payload->rejectedAccounts;

        DB::transaction(function () use ($payload, $apply, $overwrite, $report): void {
            foreach ($payload->accounts as $account) {
                $this->account($account, $apply, $overwrite, $report);
            }
            $this->settings($payload->settings, $apply, $overwrite, $report);
            if ($apply) {
                $this->audit->record('node_transfer.imported', null, null, $report->auditMetadata());
            }
        });

        return $report;
    }

    private function account(NodeAccount $account, bool $apply, bool $overwrite, NodeTransferReport $report): void
    {
        $role = Role::tryFrom($account->role);
        $usable = LegacyScrypt::isWellFormed($account->passwordHash)
            && $account->name !== ''
            && ! Validator::make(['email' => $account->email], ['email' => ['required', 'email:rfc,strict', 'max:254']])->fails();
        if ($role === null || ! $usable) {
            $report->rejected++;

            return;
        }

        $existing = User::query()->where('email', $account->email)->first();
        $guideId = $account->guideSlug === null ? null : Guide::query()->where('slug', $account->guideSlug)->value('id');
        if ($existing !== null && ! $overwrite) {
            $report->existing++;
            $this->linkGuide($existing, $account, is_string($guideId) ? $guideId : null, $apply, $report);

            return;
        }

        if ($account->guideSlug !== null && $guideId === null) {
            $report->guideMissing++;
        }
        // Two-factor counts as on only when the previous CRM had confirmed it (a half-finished set-up is dropped).
        $secret = $account->twoFactorConfirmedAt !== null ? $account->twoFactorSecret : null;
        $keepsTwoFactor = $existing !== null && $existing->hasTwoFactor();
        if ($keepsTwoFactor) {
            $secret = null;
        }
        if ($secret !== null) {
            $report->withTwoFactor++;
        }
        if ($existing === null) {
            $report->created++;
        } else {
            $report->updated++;
        }
        if (! $apply) {
            return;
        }

        $row = [
            'name' => $account->name,
            'role' => $role->value,
            'password' => $account->passwordHash,
            'guide_id' => is_string($guideId) ? $guideId : $existing?->guide_id,
            'blocked_at' => $existing->blocked_at ?? ($account->active ? null : CarbonImmutable::now()),
            'last_login_at' => $this->time($account->lastLoginAt),
            'updated_at' => CarbonImmutable::now(),
        ];
        $twoFactor = [
            'two_factor_secret' => $secret !== null ? encrypt($secret) : null,
            // The previous CRM kept only a hash of each recovery code, so there is nothing to take over: an empty list.
            'two_factor_recovery_codes' => $secret !== null ? encrypt(json_encode([], JSON_THROW_ON_ERROR)) : null,
            'two_factor_confirmed_at' => $secret !== null ? ($this->time($account->twoFactorConfirmedAt) ?? CarbonImmutable::now()) : null,
        ];
        $row += $keepsTwoFactor ? [] : $twoFactor;
        if ($existing === null) {
            DB::table('users')->insert($row + [
                'id' => (string) Str::uuid7(),
                'email' => $account->email,
                'email_verified_at' => CarbonImmutable::now(),
                'created_at' => $this->time($account->createdAt) ?? CarbonImmutable::now(),
            ]);
        } else {
            DB::table('users')->where('id', $existing->id)->update($row);
            $this->sessions->end($existing);
        }
    }

    /** Links a trip leader who exists here without a guide profile to that profile; changes nothing else. */
    private function linkGuide(User $existing, NodeAccount $account, ?string $guideId, bool $apply, NodeTransferReport $report): void
    {
        if ($account->guideSlug === null || $existing->guide_id !== null || $existing->role !== Role::TripLeader) {
            return;
        }
        if ($guideId === null) {
            $report->guideMissing++;

            return;
        }
        $report->guideLinked++;
        if ($apply) {
            DB::table('users')->where('id', $existing->id)->update(['guide_id' => $guideId, 'updated_at' => CarbonImmutable::now()]);
        }
    }

    /**
     * @param  array<string, mixed>  $stored  key of the previous CRM => value
     */
    private function settings(array $stored, bool $apply, bool $overwrite, NodeTransferReport $report): void
    {
        foreach ($stored as $key => $value) {
            $nodeKey = (string) $key;
            if (! NodeSettingKeys::isTransferred($nodeKey)) {
                continue;
            }
            $key = NodeSettingKeys::localKey($nodeKey);
            $chosenHere = ! $overwrite && $this->settings->isChosenHere($key);
            $outcome = $this->settings->restore($key, $value, $apply && ! $chosenHere);
            if ($outcome === SettingRestore::Saved && $chosenHere) {
                $report->settingsKept[] = $nodeKey;
            } elseif ($outcome === SettingRestore::Saved) {
                $report->settingsSaved[] = $nodeKey;
            } elseif ($outcome === SettingRestore::Unchanged) {
                $report->settingsUnchanged++;
            } elseif ($outcome === SettingRestore::Unknown) {
                $report->settingsUnknown[] = $nodeKey;
            } else {
                $report->settingsInvalid[] = $nodeKey;
            }
        }
    }

    private function time(?string $text): ?CarbonImmutable
    {
        if ($text === null) {
            return null;
        }
        try {
            return CarbonImmutable::parse($text);
        } catch (Throwable) {
            return null;
        }
    }
}
