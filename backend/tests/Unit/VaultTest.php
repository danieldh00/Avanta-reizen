<?php

namespace Tests\Unit;

use App\Support\Vault\Vault;
use App\Support\Vault\VaultException;
use App\Support\Vault\VaultKeyring;
use PHPUnit\Framework\TestCase;

/**
 * The vault: same format, key id and derived keys as the old app, AAD per record, tamper detection and rotation.
 */
class VaultTest extends TestCase
{
    /** Test key 00 01 02 … 1f (never a real key). */
    private const KEY = '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f';

    private const OTHER_KEY = '1f1e1d1c1b1a191817161514131211100f0e0d0c0b0a09080706050403020100';

    /** Sealed by the old app (app/src/security/vault.js) with KEY and context persons:identity_data:abc. */
    private const SEALED_BY_OLD_APP = 'v2.a19b810a1b307c26.XKTNAn85REzFh0t2.o2IK9QHo7xFGe_UX3DaZDg.UnP4GP0_TZTxMq-Ioa6KnaV6f5-ol73RX-Mla_1H2DROzmwC11Cq30nCNoV3tKuMmL3G';

    private function vault(string $key = self::KEY, string ...$previous): Vault
    {
        return new Vault(VaultKeyring::fromHex($key, array_values($previous)));
    }

    public function test_it_opens_a_value_sealed_by_the_old_app(): void
    {
        $vault = $this->vault();

        $this->assertSame('a19b810a1b307c26', $vault->keyId());
        $this->assertSame(
            ['birth_date' => '2001-02-03', 'church' => 'Gereformeerd'],
            $vault->open(self::SEALED_BY_OLD_APP, 'persons:identity_data:abc'),
        );
    }

    public function test_derived_keys_match_the_old_app(): void
    {
        $this->assertSame(
            '1d4b686a5028e89450f8573ce291380666c8f29eb8fb27b574437a7c43e78653',
            bin2hex($this->vault()->deriveKey('persons:match')),
        );
        $this->assertNotSame($this->vault()->deriveKey('a'), $this->vault()->deriveKey('b'));
    }

    public function test_seal_and_open_round_trip_with_a_fresh_iv(): void
    {
        $vault = $this->vault();
        $value = ['particulars' => 'Notenallergie — épi', 'n' => 3];

        $first = $vault->seal($value, 'persons:health_data:1');
        $second = $vault->seal($value, 'persons:health_data:1');

        $this->assertNotSame($first, $second);
        $this->assertStringStartsWith('v2.a19b810a1b307c26.', $first);
        $this->assertStringNotContainsString('Notenallergie', $first);
        $this->assertSame($value, $vault->open($first, 'persons:health_data:1'));
        $this->assertTrue($vault->isCurrent($first));
    }

    public function test_another_context_does_not_open(): void
    {
        $vault = $this->vault();
        $sealed = $vault->seal(['a' => 'b'], 'persons:health_data:1');

        $this->expectException(VaultException::class);
        $vault->open($sealed, 'persons:health_data:2');
    }

    public function test_tampered_data_does_not_open(): void
    {
        $vault = $this->vault();
        $parts = explode('.', $vault->seal(['a' => 'b'], 'ctx'));
        $parts[4] = strrev($parts[4]);

        $this->expectException(VaultException::class);
        $vault->open(implode('.', $parts), 'ctx');
    }

    public function test_unknown_format_and_unknown_key_are_refused(): void
    {
        $vault = $this->vault();
        foreach (['', 'v1.a.b.c', 'v2.a19b810a1b307c26.x.y', 'v2.a19b810a1b307c26.!!.??.zz'] as $bad) {
            try {
                $vault->open($bad, 'ctx');
                $this->fail('opened '.$bad);
            } catch (VaultException $exception) {
                $this->assertStringNotContainsString('ctx', $exception->getMessage());
            }
        }

        $this->expectExceptionMessage('Unknown vault key.');
        $this->vault(self::OTHER_KEY)->open($vault->seal(['a' => 'b'], 'ctx'), 'ctx');
    }

    public function test_an_empty_context_is_refused(): void
    {
        $this->expectException(VaultException::class);
        $this->vault()->seal(['a' => 'b'], '');
    }

    public function test_after_rotation_old_values_open_and_are_not_current(): void
    {
        $old = $this->vault();
        $sealed = $old->seal(['a' => 'b'], 'ctx');
        $rotated = $this->vault(self::OTHER_KEY, self::KEY);

        $this->assertSame(['a' => 'b'], $rotated->open($sealed, 'ctx'));
        $this->assertFalse($rotated->isCurrent($sealed));
        $this->assertSame([$old->deriveKey('persons:match')], $rotated->previousDerivedKeys('persons:match'));
        $this->assertSame([], $old->previousDerivedKeys('persons:match'));
    }

    public function test_malformed_keys_are_refused(): void
    {
        $this->expectException(VaultException::class);
        VaultKeyring::fromHex('abc');
    }

    public function test_an_empty_purpose_is_refused(): void
    {
        $this->expectException(VaultException::class);
        $this->vault()->deriveKey('');
    }
}
