<?php

namespace Tests\Unit;

use App\Domains\Redirects\SitePath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The one spelling of an address, equal to `normalizePath` of the site (app/src/site/redirects.js).
 */
class SitePathTest extends TestCase
{
    /** @return array<string, array{string, string|null}> */
    public static function paths(): array
    {
        return [
            'plain' => ['/reis/noorwegen/', '/reis/noorwegen/'],
            'accent' => ['/café/', '/caf%C3%A9/'],
            'encoded accent' => ['/caf%c3%a9/', '/caf%C3%A9/'],
            'needless code' => ['/%6Fud/', '/oud/'],
            'reserved code stays' => ['/a%2fb/', '/a%2Fb/'],
            'percent stays' => ['/100%25/', '/100%25/'],
            'query and fragment go' => ['/a/?b=1#c', '/a/'],
            'other host' => ['//evil.example/', null],
            'backslash' => ['/\\evil', null],
            'space' => ['/a b/', null],
            'broken code' => ['/a%zz/', null],
            'no utf-8' => ['/a%E9/', null],
            'nul' => ['/a%00/', null],
            'no slash' => ['a/', null],
        ];
    }

    #[DataProvider('paths')]
    public function test_a_path_has_one_spelling(string $value, ?string $expected): void
    {
        $this->assertSame($expected, SitePath::normalize($value));
        if ($expected !== null) {
            $this->assertSame($expected, SitePath::normalize($expected), 'normalising twice changes nothing');
        }
    }
}
