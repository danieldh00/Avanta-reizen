<?php

namespace App\Domains\Cms;

/**
 * The two menus of the site: the main menu (with one level of submenu) and the footer menu.
 */
enum MenuName: string
{
    case Main = 'hoofd';
    case Footer = 'voet';

    public function label(): string
    {
        return match ($this) {
            self::Main => 'Hoofdmenu',
            self::Footer => 'Menu in de voettekst',
        };
    }
}
