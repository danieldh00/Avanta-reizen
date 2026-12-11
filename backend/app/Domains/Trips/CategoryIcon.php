<?php

namespace App\Domains\Trips;

/**
 * The icons a travel type can get: the site's own SVG set (the same names as the public site). Empty means "the icon
 * that belongs to the slug".
 */
final class CategoryIcon
{
    /** @var list<string> */
    public const CHOICES = [
        'avanta-vervoer', 'hostel', 'jeugd', 'jongeren', 'kamperen', 'ov', 'plusreis', 'verre-reizen', 'vliegreis', 'wintersport',
    ];
}
