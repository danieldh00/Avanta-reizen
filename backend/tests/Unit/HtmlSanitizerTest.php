<?php

namespace Tests\Unit;

use App\Support\Html\HtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The sanitizer uses the native HTML parser on PHP 8.4+ and masterminds/html5 before; the tests compare exact
 * output only where both parsers agree, and otherwise check what must and must not be in it.
 */
class HtmlSanitizerTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function exact(): array
    {
        return [
            'formatting stays' => ['<p>a <strong>b</strong> <em>c</em> <u>d</u></p><ul><li>e</li></ul>', '<p>a <strong>b</strong> <em>c</em> <u>d</u></p><ul><li>e</li></ul>'],
            'h1 becomes h2, h6 becomes h5' => ['<h1>T</h1><h6>S</h6>', '<h2>T</h2><h5>S</h5>'],
            'script and style disappear with content' => ['<p>a</p><script>alert(1)</script><style>p{}</style>', '<p>a</p>'],
            'iframe disappears' => ['<iframe src="https://example.com">x</iframe><p>b</p>', '<p>b</p>'],
            'unknown tag keeps its text' => ['<div><span>keep</span></div>', 'keep'],
            'event handlers and styles disappear' => ['<p onclick="x()" style="color:red" class="c">a</p>', '<p>a</p>'],
            'javascript link loses its tag' => ['<p><a href="javascript:alert(1)">x</a></p>', '<p>x</p>'],
            'relative link stays, target goes' => ['<a href="/faq/" target="_blank">y</a>', '<a href="/faq/">y</a>'],
            'empty paragraphs disappear' => ['<p>&nbsp;</p><p><br></p><p> </p><p>x</p>', '<p>x</p>'],
            'image without safe source disappears' => ['<img src="data:image/png;base64,AA"><img alt="a">', ''],
            'empty input' => ["  \n ", ''],
        ];
    }

    #[DataProvider('exact')]
    public function test_clean(string $input, string $expected): void
    {
        $this->assertSame($expected, (new HtmlSanitizer)->clean($input));
    }

    public function test_tel_and_mailto_links_stay(): void
    {
        $clean = (new HtmlSanitizer)->clean('<a href="tel:+31201234567">t</a> <a href="mailto:info@example.com">m</a>');

        $this->assertStringContainsString('<a href="tel:', $clean);
        $this->assertStringContainsString('<a href="mailto:', $clean);
    }

    public function test_numeric_attributes_only_as_number(): void
    {
        $sanitizer = new HtmlSanitizer;
        $image = $sanitizer->clean('<img src="/m/a.webp" width="abc" height="20" alt="">');
        $table = $sanitizer->clean('<table><tr><td colspan="2">c</td><td rowspan="x">d</td></tr></table>');

        $this->assertStringContainsString('src="/m/a.webp"', $image);
        $this->assertStringContainsString('height="20"', $image);
        $this->assertStringNotContainsString('width', $image);
        $this->assertStringContainsString('colspan="2"', $table);
        $this->assertStringNotContainsString('rowspan', $table);
    }

    #[DataProvider('longRuns')]
    public function test_a_long_run_of_hard_spaces_never_wipes_the_text(int $spaces): void
    {
        $run = str_repeat("\u{00A0}", $spaces);
        $clean = (new HtmlSanitizer)->clean("<p>Begin</p><p>{$run}ingesprongen</p><p>{$run}</p><p>Einde</p>");

        $this->assertStringStartsWith('<p>Begin</p><p>', $clean);
        $this->assertStringContainsString('ingesprongen</p>', $clean);
        $this->assertStringEndsWith('ingesprongen</p><p>Einde</p>', $clean);
    }

    /**
     * @return array<int, array{int}>
     */
    public static function longRuns(): array
    {
        return ['19' => [19], '24' => [24], '500' => [500], '20000' => [20_000]];
    }

    public function test_null_is_empty(): void
    {
        $this->assertSame('', (new HtmlSanitizer)->clean(null));
    }

    public function test_has_text(): void
    {
        $this->assertTrue(HtmlSanitizer::hasText('<p>Ja</p>'));
        $this->assertFalse(HtmlSanitizer::hasText('<p>&nbsp;</p><br />'));
        $this->assertFalse(HtmlSanitizer::hasText(''));
    }
}
