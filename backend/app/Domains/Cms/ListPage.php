<?php

namespace App\Domains\Cms;

/**
 * The list pages with an editable header: key, name in the CRM and address on the site (empty for the booking form,
 * which shows its header on every trip).
 */
enum ListPage: string
{
    case Trips = 'reis';
    case Guides = 'reisleider';
    case Blog = 'blog';
    case Faq = 'faq';
    case Booking = 'aanmelden';

    public function label(): string
    {
        return match ($this) {
            self::Trips => 'Reizen',
            self::Guides => 'Reisleiders',
            self::Blog => 'Blog',
            self::Faq => 'Veelgestelde vragen',
            self::Booking => 'Aanmelden (formulier bij een reis)',
        };
    }

    public function path(): string
    {
        return match ($this) {
            self::Trips => '/reis/',
            self::Guides => '/reisleider/',
            self::Blog => '/blog/',
            self::Faq => '/faq/',
            self::Booking => '',
        };
    }
}
