<?php

namespace App\Domains\Redirects;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A page, post, trip, guide or category got another address. Fired by RedirectRegistry after the redirect is saved,
 * inside the same transaction, so a listener (for example the menus, which hold plain addresses) can follow.
 */
final class ContentMoved
{
    use Dispatchable;

    public function __construct(public readonly string $fromPath, public readonly string $toPath) {}
}
