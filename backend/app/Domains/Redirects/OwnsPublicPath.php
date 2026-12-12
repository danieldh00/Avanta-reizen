<?php

namespace App\Domains\Redirects;

/**
 * For a model with its own address on the public site. When such a record is created on an address that has a
 * redirect (an old address of other content, or of something deleted), that redirect is removed in the same
 * transaction: the new content is reachable on its own address instead of sending visitors elsewhere. A change of
 * address goes through RedirectRegistry::recordMove, which already does the same for the new path.
 */
trait OwnsPublicPath
{
    /** The address of this record on the public site, starting and ending with `/`. */
    abstract public function ownPublicPath(): string;

    public static function bootOwnsPublicPath(): void
    {
        static::created(function (self $model): void {
            app(RedirectRegistry::class)->forgetPath($model->ownPublicPath());
        });
    }
}
