<?php

namespace App\Domains\Traveller;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One-time links and codes of the traveller account. Only the SHA-256 of a link and a salted hash of a code are
 * stored. At most MAX_PER_HOUR per account and kind, counted under a lock on the account so parallel requests cannot
 * get round the limit. A code has six digits, lives ten minutes and allows five attempts.
 */
final class TravellerTokens
{
    /** Minutes a link or code is valid, per kind. */
    public const MINUTES = ['bevestigen' => 1440, 'herstellen' => 60, 'melding' => 60, 'code' => 10];

    public const MAX_PER_HOUR = 3;

    public const MAX_CODE_ATTEMPTS = 5;

    public const STEP_UP_MINUTES = 15;

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Whether a string can be a token (stops queries with nonsense or huge input). */
    public static function shapeOk(mixed $token): bool
    {
        return is_string($token) && preg_match('/^[A-Za-z0-9_-]{20,100}$/', $token) === 1;
    }

    /**
     * A new link token for `bevestigen` or `herstellen` (or a `melding`, which has no usable link). Empty when the
     * limit of this hour is reached or the account is gone.
     */
    public function createLink(CustomerAccount $account, string $purpose): string
    {
        return DB::transaction(function () use ($account, $purpose): string {
            if (! $this->lock($account) || $this->overLimit($account, $purpose)) {
                return '';
            }
            $token = Str::random(43);
            $this->insert($account, $purpose, self::hash($token), $purpose === 'melding');

            return $token;
        });
    }

    /**
     * A new code of six digits; an earlier open code stops working. Empty when the limit of this hour is reached.
     */
    public function createCode(CustomerAccount $account): string
    {
        return DB::transaction(function () use ($account): string {
            if (! $this->lock($account) || $this->overLimit($account, 'code')) {
                return '';
            }
            $this->useAll($account, 'code');
            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $nonce = bin2hex(random_bytes(12));
            $this->insert($account, 'code', $this->codeHash($nonce, $account, $code));

            return $code;
        });
    }

    /**
     * The open link behind a token, locked until the end of the transaction so it can be used once.
     */
    public function findLink(string $token, string $purpose): ?CustomerToken
    {
        if (! self::shapeOk($token)) {
            return null;
        }

        return CustomerToken::query()->where('token_hash', self::hash($token))->where('purpose', $purpose)
            ->whereNull('used_at')->where('expires_at', '>', now())->lockForUpdate()->first();
    }

    /**
     * Checks a code. Every wrong attempt counts; after five the code is gone. 'ok', 'fout' (wrong, try again) or 'op'
     * (no valid code: expired, used up or never asked for).
     */
    public function checkCode(CustomerAccount $account, string $given): string
    {
        return DB::transaction(function () use ($account, $given): string {
            $row = CustomerToken::query()->where('account_id', $account->id)->where('purpose', 'code')->whereNull('used_at')
                ->where('expires_at', '>', now())->orderByDesc('created_at')->lockForUpdate()->first();
            if ($row === null || $row->attempts >= self::MAX_CODE_ATTEMPTS) {
                return 'op';
            }
            $nonce = explode('.', $row->token_hash)[0];
            $digits = preg_replace('/\s/', '', $given) ?? '';
            $actual = $this->codeHash($nonce, $account, preg_match('/^\d{6}$/', $digits) === 1 ? $digits : 'x');
            if (! hash_equals($row->token_hash, $actual)) {
                $row->attempts += 1;
                $row->save();

                return $row->attempts >= self::MAX_CODE_ATTEMPTS ? 'op' : 'fout';
            }
            $row->used_at = now()->toImmutable();
            $row->save();

            return 'ok';
        });
    }

    /** Marks every open link of a kind as used (after one of them was used). */
    public function useAll(CustomerAccount $account, string $purpose): void
    {
        CustomerToken::query()->where('account_id', $account->id)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);
    }

    /** Removes what expired a day ago. */
    public function purgeExpired(): void
    {
        CustomerToken::query()->where('expires_at', '<', now()->subDay())->delete();
    }

    private function lock(CustomerAccount $account): bool
    {
        return CustomerAccount::query()->whereKey($account->id)->lockForUpdate()->exists();
    }

    private function overLimit(CustomerAccount $account, string $purpose): bool
    {
        return CustomerToken::query()->where('account_id', $account->id)->where('purpose', $purpose)
            ->where('created_at', '>', now()->subHour())->count() >= self::MAX_PER_HOUR;
    }

    private function insert(CustomerAccount $account, string $purpose, string $hash, bool $used = false): void
    {
        $token = new CustomerToken;
        $token->token_hash = $hash;
        $token->account_id = $account->id;
        $token->purpose = $purpose;
        $token->expires_at = now()->addMinutes(self::MINUTES[$purpose])->toImmutable();
        $token->used_at = $used ? now()->toImmutable() : null;
        $token->attempts = 0;
        $token->save();
    }

    private function codeHash(string $nonce, CustomerAccount $account, string $code): string
    {
        return $nonce.'.'.hash('sha256', $nonce.':'.$account->id.':'.$code);
    }
}
