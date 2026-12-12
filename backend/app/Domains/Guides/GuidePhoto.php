<?php

namespace App\Domains\Guides;

/**
 * The two single photos of a guide, by the name in the URL: the portrait (list and page) and the second photo next
 * to it on the page.
 */
enum GuidePhoto: string
{
    case Portrait = 'portret';
    case Header = 'kopfoto';

    /** The column that holds the library id. */
    public function column(): string
    {
        return match ($this) {
            self::Portrait => 'portrait_media_id',
            self::Header => 'header_media_id',
        };
    }
}
