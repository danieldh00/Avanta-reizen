<?php

namespace Tests\Unit;

use App\Domains\Import\WordPressSite;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class WordPressSiteRedirectTest extends TestCase
{
    #[Test]
    public function it_follows_a_redirect_on_the_site_itself(): void
    {
        Http::fake([
            'https://www.example.test/oud/' => Http::response('', 301, ['Location' => '/nieuw/']),
            'https://www.example.test/nieuw/' => Http::response('<html>ok</html>'),
        ]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->assertSame('<html>ok</html>', $site->page('https://www.example.test/oud/'));
    }

    #[Test]
    public function it_refuses_a_redirect_to_another_host(): void
    {
        Http::fake([
            'https://www.example.test/oud/' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest']),
        ]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->expectException(RuntimeException::class);
        $site->page('https://www.example.test/oud/');
    }

    #[Test]
    public function a_photo_behind_a_foreign_redirect_is_skipped(): void
    {
        Http::fake([
            'https://www.example.test/foto.jpg' => Http::response('', 302, ['Location' => 'https://other.test/foto.jpg']),
        ]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->assertNull($site->photo('https://www.example.test/foto.jpg'));
    }

    #[Test]
    public function a_photo_over_the_size_limit_is_skipped(): void
    {
        Http::fake([
            'https://www.example.test/groot.jpg' => Http::response(str_repeat('x', WordPressSite::MAX_PHOTO_BYTES + 1), 200, ['Content-Type' => 'image/jpeg']),
        ]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->assertNull($site->photo('https://www.example.test/groot.jpg'));
    }

    #[Test]
    public function a_photo_that_times_out_is_skipped(): void
    {
        Http::fake([
            'https://www.example.test/traag.jpg' => fn () => throw new ConnectionException('timeout'),
        ]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->assertNull($site->photo('https://www.example.test/traag.jpg'));
    }

    #[Test]
    public function it_resolves_a_relative_location_without_a_leading_slash(): void
    {
        Http::fake([
            'https://www.example.test/a/oud' => Http::response('', 301, ['Location' => 'nieuw/']),
            'https://www.example.test/a/nieuw/' => Http::response('ok'),
        ]);
        $site = new WordPressSite('https://www.example.test/', '', 0);

        $this->assertSame('ok', $site->page('https://www.example.test/a/oud'));
    }

    #[Test]
    public function it_stops_after_three_redirects(): void
    {
        Http::fake(['https://www.example.test/*' => Http::response('', 301, ['Location' => '/lus/'])]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Te veel doorverwijzingen.');
        $site->page('https://www.example.test/lus/');
    }

    #[Test]
    public function a_redirect_without_location_is_an_error_status(): void
    {
        Http::fake(['https://www.example.test/leeg/' => Http::response('', 302)]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('HTTP 302');
        $site->page('https://www.example.test/leeg/');
    }

    #[Test]
    public function a_location_with_only_a_query_keeps_the_path(): void
    {
        Http::fake([
            'https://www.example.test/a/pagina/' => Http::response('', 301, ['Location' => '?p=12']),
            'https://www.example.test/a/pagina/?p=12' => Http::response('ok'),
        ]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->assertSame('ok', $site->page('https://www.example.test/a/pagina/'));
    }

    #[Test]
    public function only_a_youtube_still_image_may_be_fetched_outside_the_site(): void
    {
        Http::fake(['*' => Http::response('x', 200, ['Content-Type' => 'image/jpeg'])]);
        $site = new WordPressSite('https://www.example.test', '', 0);

        $this->assertSame([], $site->posterUrls('te/kort'));
        $this->assertCount(2, $site->posterUrls('Cs45NTbOzqg'));
        $this->assertNotNull($site->photo('https://i.ytimg.com/vi/Cs45NTbOzqg/hqdefault.jpg'));
        $this->assertNull($site->photo('https://i.ytimg.com/andere/pad.jpg'));
        $this->assertNull($site->photo('https://evil.test/vi/Cs45NTbOzqg/hqdefault.jpg'));
    }
}
