<?php

namespace App\Domains\Import;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads the old WordPress site: pages through a cache on disk (a second run reads the cache, the site is spared), with
 * a pause between requests, and the sitemaps grouped by kind. Only addresses on the site itself are fetched.
 */
class WordPressSite
{
    /** Largest photo the import downloads. */
    public const MAX_PHOTO_BYTES = 15 * 1024 * 1024;

    private const USER_AGENT = 'Mozilla/5.0 (compatible; AvantaSiteImport/2.0)';

    private readonly string $host;

    private readonly string $origin;

    /**
     * @param  string  $base  Address of the site, e.g. https://www.avantareizen.nl
     * @param  string  $cache  Folder for the cached pages ('' for no cache)
     * @param  int  $delayMs  Pause before every request to the site
     */
    public function __construct(public readonly string $base, private readonly string $cache, private readonly int $delayMs)
    {
        $host = parse_url($base, PHP_URL_HOST);
        if (! is_string($host) || parse_url($base, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Het adres van de site moet met https:// beginnen.');
        }
        $this->host = strtolower($host);
        $this->origin = rtrim($base, '/');
    }

    /** Whether an address is on the site itself (https, same host). */
    public function owns(string $url): bool
    {
        return parse_url($url, PHP_URL_SCHEME) === 'https' && strtolower((string) parse_url($url, PHP_URL_HOST)) === $this->host;
    }

    /** Host of the still images of YouTube videos, the only place outside the site a photo is fetched from. */
    private const POSTER_HOST = 'i.ytimg.com';

    /**
     * The still image addresses of a YouTube video, best first (empty for anything that is no video id). The slider of
     * the old homepage has no photo of its own for a video slide.
     *
     * @return list<string>
     */
    public function posterUrls(string $videoId): array
    {
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId) !== 1) {
            return [];
        }

        return array_map(fn (string $name): string => 'https://'.self::POSTER_HOST."/vi/{$videoId}/{$name}.jpg", ['maxresdefault', 'hqdefault']);
    }

    /** Whether an address may be fetched: on the site itself, or a YouTube still image. */
    private function mayFetch(string $url): bool
    {
        return $this->owns($url) || (parse_url($url, PHP_URL_SCHEME) === 'https' && strtolower((string) parse_url($url, PHP_URL_HOST)) === self::POSTER_HOST
            && preg_match('~^/vi/[A-Za-z0-9_-]{11}/[a-z]+\.jpg$~', (string) parse_url($url, PHP_URL_PATH)) === 1);
    }

    /** Whether a link points at the site, with or without www and over http or https (for rewriting links). */
    public function linksHere(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) && preg_replace('/^www\./', '', $host) === preg_replace('/^www\./', '', $this->host);
    }

    /** An address on the site for a path such as /blog/. */
    public function url(string $path): string
    {
        return rtrim($this->base, '/').'/'.ltrim($path, '/');
    }

    /** The HTML (or XML) of a page on the site, from the cache when it is there. */
    public function page(string $url): string
    {
        if (! $this->owns($url)) {
            throw new RuntimeException('Adres buiten de site overgeslagen.');
        }
        $file = $this->cache === '' ? '' : $this->cache.'/'.sha1($url).'.html';
        if ($file !== '' && File::exists($file) && File::size($file) > 0) {
            return File::get($file);
        }
        $this->pause();
        $response = $this->fetch($url, 30);
        if (! $response->successful()) {
            throw new RuntimeException("HTTP {$response->status()}");
        }
        $body = $response->body();
        if ($file !== '') {
            File::ensureDirectoryExists($this->cache);
            File::put($file, $body);
        }

        return $body;
    }

    /**
     * The addresses in the sitemaps per kind (post, page, guide, journey, journey-category, faq-category, ...);
     * addresses of photos and of other sites are left out.
     *
     * @return array<string, list<string>>
     */
    public function sitemaps(): array
    {
        $groups = [];
        foreach ($this->locations($this->page($this->url('/sitemap_index.xml'))) as $sitemap) {
            $kind = preg_match('~/([a-z_-]+)-sitemap\d*\.xml$~', $sitemap, $match) === 1 ? $match[1] : 'overig';
            foreach ($this->locations($this->page($sitemap)) as $url) {
                if ($this->owns($url) && preg_match('/\.(jpe?g|png|webp|gif)$/i', $url) !== 1) {
                    $groups[$kind][] = $url;
                }
            }
        }

        return $groups;
    }

    /**
     * Downloads a photo from the site (never from the cache): its bytes, or null when it is no photo or too big.
     */
    public function photo(string $url): ?string
    {
        if (! $this->mayFetch($url)) {
            return null;
        }
        $this->pause();
        try {
            $response = $this->fetch($url, 60);
        } catch (RuntimeException|ConnectionException) {
            return null;
        }
        $type = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        $declared = (int) $response->header('Content-Length');
        if (! $response->successful() || ! in_array($type, ['image/jpeg', 'image/png', 'image/webp'], true) || $declared > self::MAX_PHOTO_BYTES) {
            return null;
        }
        // Read at most one byte over the limit, so a photo without a (true) Content-Length cannot fill the memory.
        $body = '';
        try {
            $stream = $response->toPsrResponse()->getBody();
            while (! $stream->eof() && strlen($body) <= self::MAX_PHOTO_BYTES) {
                $body .= $stream->read(65536);
            }
        } catch (RuntimeException) {
            return null;
        }
        if (strlen($body) > self::MAX_PHOTO_BYTES) {
            return null;
        }

        return $body;
    }

    /**
     * A GET that follows redirects by hand (at most 3), so every hop stays on the site itself.
     * A redirect to another host, to http or beyond the limit ends in an exception.
     */
    private function fetch(string $url, int $timeoutSeconds): Response
    {
        for ($hop = 0; $hop <= 3; $hop++) {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                ->withoutRedirecting()
                ->withOptions(['stream' => true])
                ->timeout($timeoutSeconds)
                ->get($url);
            if ($response->status() < 300 || $response->status() >= 400) {
                return $response;
            }
            $location = $response->header('Location');
            if ($location === '') {
                return $response;
            }
            $url = $this->resolve($url, $location);
            if (! $this->mayFetch($url)) {
                throw new RuntimeException('Doorverwijzing buiten de site geweigerd.');
            }
        }

        throw new RuntimeException('Te veel doorverwijzingen.');
    }

    /** The absolute address a Location header points to, seen from the page that sent it. */
    private function resolve(string $from, string $location): string
    {
        if (preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $location) === 1) {
            return $location;
        }
        if (str_starts_with($location, '/')) {
            return $this->origin.$location;
        }
        $path = (string) parse_url($from, PHP_URL_PATH);
        if (str_starts_with($location, '?')) {
            return $this->origin.$path.$location;
        }

        return $this->origin.substr($path, 0, (int) strrpos($path, '/') + 1).$location;
    }

    /**
     * @return list<string>
     */
    private function locations(string $xml): array
    {
        preg_match_all('~<loc>\s*([^<\s]+)\s*</loc>~', $xml, $matches);

        return array_map(fn (string $url): string => html_entity_decode($url, ENT_QUOTES | ENT_XML1), $matches[1]);
    }

    private function pause(): void
    {
        if ($this->delayMs > 0) {
            usleep($this->delayMs * 1000);
        }
    }
}
