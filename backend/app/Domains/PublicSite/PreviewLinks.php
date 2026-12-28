<?php

namespace App\Domains\PublicSite;

use App\Domains\Blog\Post;
use App\Domains\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Temporary addresses for the preview of a concept on the public site (/voorbeeld/{token}/). The public site has no CRM
 * session, so the random token is the only key: it lives in the cache for MINUTES, points at one page or post and shows
 * its concept as it is at that moment. Only a hash of the token is kept.
 */
final class PreviewLinks
{
    /** How long an address works. */
    public const MINUTES = 30;

    public const TOKEN_LENGTH = 43;

    /**
     * A new address for this page or post, as a path of the public site.
     */
    public function create(Page|Post $content): string
    {
        $token = Str::random(self::TOKEN_LENGTH);
        Cache::put(self::key($token), ['kind' => $content instanceof Page ? 'page' : 'post', 'id' => $content->id], now()->addMinutes(self::MINUTES));

        return '/voorbeeld/'.$token.'/';
    }

    /**
     * The page or post behind a token, or null when the address expired, never existed or the content is gone.
     */
    public function find(string $token): Page|Post|null
    {
        $stored = Cache::get(self::key($token));
        $id = is_array($stored) ? ($stored['id'] ?? null) : null;
        if (! is_array($stored) || ! is_string($id)) {
            return null;
        }

        return ($stored['kind'] ?? null) === 'page' ? Page::query()->find($id) : Post::query()->find($id);
    }

    private static function key(string $token): string
    {
        return 'preview:v1:'.hash('sha256', $token);
    }
}
