<?php

namespace App\Support\Http;

use Illuminate\Http\Request;

/**
 * Keys for rate limits. An IPv6 connection owns a whole /64 (and can pick a new address per request), so an IPv6
 * address counts per /64; an IPv4 address counts as it is, also when it is written as an IPv4-mapped IPv6 address.
 * Input is read defensively: a limit runs before the validation, so a list instead of a text must not break it.
 */
final class LimitKey
{
    /** The address of the client as a limit key. */
    public static function address(Request $request): string
    {
        return self::network((string) $request->ip());
    }

    /** One address as a limit key: the /64 of an IPv6 address, anything else unchanged. */
    public static function network(string $address): string
    {
        $binary = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ? false : inet_pton($address);
        if ($binary === false) {
            return $address;
        }
        if (str_starts_with($binary, str_repeat("\0", 10)."\xff\xff")) {
            return (string) inet_ntop(substr($binary, 12));
        }

        return inet_ntop(substr($binary, 0, 8).str_repeat("\0", 8)).'/64';
    }

    /** The typed e-mail address in lower case, '' when it is missing or no text; at most 254 characters. */
    public static function email(Request $request): string
    {
        $email = $request->input('email');

        return is_string($email) ? mb_strtolower(mb_substr(trim($email), 0, 254)) : '';
    }
}
