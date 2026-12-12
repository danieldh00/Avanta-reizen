<?php

namespace App\Domains\Cms;

/**
 * A blog term is a category (/category/<slug>/) or a tag (/tag/<slug>/).
 */
enum PostTermKind: string
{
    case Category = 'categorie';
    case Tag = 'tag';

    public function plural(): string
    {
        return match ($this) {
            self::Category => 'categorieën',
            self::Tag => 'tags',
        };
    }

    public function prefix(): string
    {
        return match ($this) {
            self::Category => '/category/',
            self::Tag => '/tag/',
        };
    }
}
