<?php

namespace App\Domains\Redirects;

/**
 * For a model with its own address on the public site. When such a record becomes visible on an address that has a
 * redirect (an old address of other content, or of something deleted), that redirect is removed in the same
 * transaction: the content is then reachable on its own address instead of sending visitors elsewhere. A record that
 * is not visible yet (a concept, offline) leaves the redirect alone, so the old address keeps working until it is
 * published. A change of address goes through RedirectRegistry::recordMove, which handles the new path itself.
 */
trait OwnsPublicPath
{
    /** The address of this record on the public site, starting and ending with `/`. */
    abstract public function ownPublicPath(): string;

    /** Whether visitors can see this record on its address; a model with a `published` column uses that. */
    public function isOnPublicSite(): bool
    {
        return ! array_key_exists('published', $this->getAttributes()) || $this->getAttribute('published') === true;
    }

    public static function bootOwnsPublicPath(): void
    {
        static::saved(function (self $model): void {
            $becameVisible = $model->wasRecentlyCreated || $model->wasChanged('published');
            if ($becameVisible && $model->isOnPublicSite()) {
                app(RedirectRegistry::class)->forgetPath($model->ownPublicPath());
            }
        });
    }
}
