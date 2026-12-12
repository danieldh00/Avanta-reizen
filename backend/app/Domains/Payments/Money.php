<?php

namespace App\Domains\Payments;

/**
 * An amount in cents as Dutch text for notes: "€ 1.250,00", "-€ 50,00".
 */
final class Money
{
    public static function format(int $cents): string
    {
        $text = '€ '.number_format(abs($cents) / 100, 2, ',', '.');

        return $cents < 0 ? '-'.$text : $text;
    }
}
