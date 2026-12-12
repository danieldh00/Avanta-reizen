<?php

namespace Tests\Unit;

use App\Domains\Import\ImportText;
use App\Domains\Import\WordPressPages;
use PHPUnit\Framework\TestCase;

/**
 * The small readers of the WordPress import: text, amounts, dates, addresses and the trip page.
 */
class ImportTextTest extends TestCase
{
    public function test_amounts_dates_and_addresses(): void
    {
        $this->assertSame(184900, ImportText::cents('€1.849,-'));
        $this->assertSame(79950, ImportText::cents('€ 799,50'));
        $this->assertNull(ImportText::cents('gratis'));
        $this->assertSame('2030-02-05', ImportText::date('vertrek 5-2-2030'));
        $this->assertNull(ImportText::date('31-02-2030'));
        $this->assertSame('https://x.test/a.jpg', ImportText::backgroundUrl("background-image: url('https://x.test/a.jpg'); "));
        $this->assertSame('mooi-land', ImportText::lastSegment('https://x.test/reis-categorie/mooi-land/'));
        $this->assertSame('/over-ons/team/', ImportText::path('https://x.test/over-ons/team'));
        $this->assertSame('/', ImportText::path('https://x.test'));
        $this->assertSame('Een twee drie', ImportText::line("  Een\u{00A0}twee \n drie "));
    }

    public function test_a_summary_is_cut_on_a_word(): void
    {
        $summary = ImportText::summary('<p>'.str_repeat('woord ', 100).'</p>', 50);

        $this->assertLessThanOrEqual(52, mb_strlen($summary));
        $this->assertStringEndsWith(' …', $summary);
    }

    public function test_the_trip_page_gives_prices_dates_and_places(): void
    {
        $html = '<html><body class="postid-9"><h1 class="page-header__title">Reis</h1><div class="page-content"><div class="page-content__text"><p>Tekst [NOG 3 PLAATSEN]</p></div></div>
            <div class="trip__meta"><span class="trip__price"><span class="trip__price--old">&euro;1.000,-</span> &euro;900,-</span><span class="trip__offer-date">tot 1-3-2030</span>
            <dl><dt>Vertrek</dt><dd>01-04-2030</dd><dt>Reisduur</dt><dd>12 dagen</dd></dl><span class="btn btn--inactive">Volgeboekt</span></div></body></html>';

        $trip = WordPressPages::trip($html, 'https://x.test/reis/een-reis/');

        $this->assertSame(9, $trip['legacy_id']);
        $this->assertSame('een-reis', $trip['slug']);
        $this->assertSame(90000, $trip['price_cents']);
        $this->assertSame(100000, $trip['old_price_cents']);
        $this->assertSame('2030-03-01', $trip['offer_until']);
        $this->assertSame('2030-04-01', $trip['departure_date']);
        $this->assertSame(12, $trip['duration_days']);
        $this->assertTrue($trip['fully_booked']);
        $this->assertSame('nog 3 plaatsen', $trip['status_label']);
    }
}
