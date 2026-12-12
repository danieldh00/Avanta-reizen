<?php

namespace Tests\Unit;

use App\Support\Net\PublicAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PublicAddressTest extends TestCase
{
    /**
     * @return array<string, array{string, bool}>
     */
    public static function addresses(): array
    {
        return [
            'public IPv4' => ['8.8.8.8', true],
            'public IPv6' => ['2a00:1450:4001::1', true],
            'just outside CGNAT' => ['100.128.0.1', true],
            'loopback' => ['127.0.0.1', false],
            'private' => ['10.1.2.3', false],
            'link local' => ['169.254.169.254', false],
            'CGNAT start' => ['100.64.0.1', false],
            'CGNAT metadata' => ['100.100.100.200', false],
            'CGNAT end' => ['100.127.255.255', false],
            'IETF assignments' => ['192.0.0.8', false],
            'benchmarking' => ['198.18.0.1', false],
            'benchmarking end' => ['198.19.255.255', false],
            'documentation' => ['203.0.113.5', false],
            'IPv6 loopback' => ['::1', false],
            'IPv6 unique local' => ['fd00::1', false],
            'IPv4-mapped loopback' => ['::ffff:127.0.0.1', false],
            'NAT64 to loopback' => ['64:ff9b::7f00:1', false],
            '6to4' => ['2002:7f00:1::1', false],
            'Teredo' => ['2001:0:4136:e378::1', false],
            'not an address' => ['mail.example.com', false],
        ];
    }

    #[DataProvider('addresses')]
    public function test_only_public_addresses_pass(string $address, bool $public): void
    {
        $this->assertSame($public, PublicAddress::isPublic($address));
    }
}
