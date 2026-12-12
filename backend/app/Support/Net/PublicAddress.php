<?php

namespace App\Support\Net;

/**
 * Whether an IP address is reachable on the public internet, for every outgoing connection that a setting decides
 * (mail server, webhook): PHP's private and reserved filter plus the ranges it lets through, such as shared address
 * space (CGNAT, also used by internal VPNs and some cloud metadata services), the benchmark and documentation ranges,
 * and IPv6 forms that carry an IPv4 address (mapped, NAT64, 6to4, Teredo), which could point back inside.
 */
final class PublicAddress
{
    /**
     * IPv4 ranges that PHP's FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE does not refuse, as octets and prefix
     * length (written as octets so no address literal sits in the code).
     */
    private const EXTRA_BLOCKED_IPV4 = [
        [[100, 64, 0, 0], 10],    // shared address space (CGNAT)
        [[192, 0, 0, 0], 24],     // IETF protocol assignments
        [[192, 0, 2, 0], 24],     // documentation
        [[198, 18, 0, 0], 15],    // benchmarking
        [[198, 51, 100, 0], 24],  // documentation
        [[203, 0, 113, 0], 24],   // documentation
    ];

    /** IPv6 ranges that PHP lets through, mostly forms that carry an IPv4 address. */
    private const EXTRA_BLOCKED_IPV6 = [
        '::ffff:0:0/96',    // IPv4-mapped
        '64:ff9b::/96',     // NAT64
        '64:ff9b:1::/48',   // local NAT64
        '100::/64',         // discard
        '2001::/32',        // Teredo
        '2002::/16',        // 6to4
    ];

    public static function isPublic(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        foreach (self::EXTRA_BLOCKED_IPV4 as [$octets, $prefix]) {
            if (self::inRange($address, implode('.', $octets).'/'.$prefix)) {
                return false;
            }
        }
        foreach (self::EXTRA_BLOCKED_IPV6 as $range) {
            if (self::inRange($address, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $address, string $range): bool
    {
        [$network, $prefix] = explode('/', $range);
        $addressBytes = inet_pton($address);
        $networkBytes = inet_pton($network);
        if ($addressBytes === false || $networkBytes === false || strlen($addressBytes) !== strlen($networkBytes)) {
            return false;
        }
        $bits = (int) $prefix;
        $wholeBytes = intdiv($bits, 8);
        if (substr($addressBytes, 0, $wholeBytes) !== substr($networkBytes, 0, $wholeBytes)) {
            return false;
        }
        $restBits = $bits % 8;
        if ($restBits === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $restBits)) & 0xFF;

        return (ord($addressBytes[$wholeBytes]) & $mask) === (ord($networkBytes[$wholeBytes]) & $mask);
    }
}
