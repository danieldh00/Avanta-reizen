<?php

namespace Tests\Unit;

use App\Domains\Payments\MollieClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The pure checks of the Mollie link: which checkout addresses and amounts are accepted.
 */
class MollieClientTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function addresses(): array
    {
        return [
            'checkout' => ['https://www.mollie.com/checkout/select-method/abc', true],
            'bare domain' => ['https://mollie.com/pay', true],
            'http' => ['http://www.mollie.com/pay', false],
            'look-alike suffix' => ['https://mollie.com.evil.example/pay', false],
            'look-alike prefix' => ['https://evilmollie.com/pay', false],
            'credentials' => ['https://user:pw@www.mollie.com/pay', false],
            'port' => ['https://www.mollie.com:8443/pay', false],
            'no host' => ['/relative', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_only_https_addresses_on_mollie_are_accepted(string $url, bool $expected): void
    {
        $this->assertSame($expected, MollieClient::isMollieUrl($url));
    }

    public function test_amounts_are_read_in_cents_and_only_in_euros(): void
    {
        $this->assertSame(27050, MollieClient::centsOf(['currency' => 'EUR', 'value' => '270.50']));
        $this->assertNull(MollieClient::centsOf(['currency' => 'USD', 'value' => '270.50']));
        $this->assertNull(MollieClient::centsOf(['currency' => 'EUR', 'value' => '270.5']));
        $this->assertNull(MollieClient::centsOf(['currency' => 'EUR', 'value' => 270.50]));
        $this->assertNull(MollieClient::centsOf([]));
    }
}
