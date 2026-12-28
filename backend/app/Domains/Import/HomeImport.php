<?php

namespace App\Domains\Import;

use App\Domains\Pages\Blocks\BlockCatalog;
use App\Domains\Pages\Blocks\BlockValidator;
use App\Domains\Pages\Page;
use App\Domains\Trips\TripCategory;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The homepage `/`: the fixed parts of the old homepage (slider, section titles, inspiration slides, "over Avanta")
 * become the homepage blocks of the new site. The page is created once and published; a homepage that already exists
 * (from an earlier run or made in the CRM) is left alone unless --update is given, and never when it is managed in the
 * CRM or has a concept open.
 *
 * @phpstan-type Home array{slides: list<array{pretitle: string, title: string, button: string, href: string, image: string|null, video: string}>, sections: array{lastMinutes: array{title: string, subtitle: string, button: string}, types: array{title: string, subtitle: string, button: string}, destinations: array{title: string, subtitle: string, button: string}, blog: array{title: string, subtitle: string, button: string}}, inspiration: list<array{title: string, text: string, image: string|null}>, about: array{title: string, text: string, linkLabel: string, href: string, image: string|null}}
 */
final class HomeImport
{
    public function __construct(private readonly ImportContext $context, private readonly BlockValidator $blocks) {}

    /**
     * @param  Home  $home
     */
    public function run(array $home): void
    {
        $existing = Page::query()->where('path', Page::HOME)->first();
        $inCrm = $existing !== null && ($existing->managed_in_crm || $existing->draft !== null);
        // A homepage without blocks is an empty placeholder, not something to protect.
        $outcome = $inCrm ? 'bestaat al' : $this->context->outcome($existing, $existing !== null && $existing->blocks !== []);
        $this->context->report->count('homepage', $outcome);
        if ($outcome === 'bestaat al') {
            return;
        }
        $blocks = $this->blocks($home);
        if ($this->context->dryRun || $blocks === []) {
            return;
        }
        DB::transaction(function () use ($existing, $blocks): void {
            if ($existing !== null && ! ImportLedger::unchangedSinceRead($existing)) {
                $this->context->report->warn('De homepage is tijdens de import in het CRM aangepast en blijft staan.', true);

                return;
            }
            $row = $existing ?? new Page(['path' => Page::HOME, 'title' => 'Homepage']);
            $row->forceFill(['blocks' => $blocks, 'published' => true, 'managed_in_crm' => false])->save();
        });
    }

    /**
     * The validated homepage blocks, or [] when they are not valid (then a warning says why).
     *
     * @param  Home  $home
     * @return list<array<string, mixed>>
     */
    private function blocks(array $home): array
    {
        $about = $home['about'];
        $sections = $home['sections'];
        $slides = array_slice($home['slides'], 0, 8);
        $inspiration = array_slice($home['inspiration'], 0, 8);
        $blocks = [
            $this->block('home-slider', [
                'dias' => array_map(fn (array $slide): array => [
                    'bovenkop' => $slide['pretitle'], 'titel' => $slide['title'], 'knoptekst' => $slide['button'],
                    'link' => $slide['href'] === '' ? '' : $this->link($slide['href']), 'youtube' => $slide['video'],
                ], $slides),
                'fotos' => $this->photos($slides),
            ]),
            $this->block('home-zoekbalk', []),
            $this->block('home-lastminutes', $this->titled($sections['lastMinutes'], true)),
            $this->block('home-reistypes', $this->titled($sections['types'], false)),
            $this->block('home-inspiratie', [
                'dias' => array_map(fn (array $item): array => ['titel' => $item['title'], 'tekst' => $item['text']], $inspiration),
                'fotos' => $this->photos($inspiration),
            ]),
            $this->block('home-bestemmingen', $this->titled($sections['destinations'], false)),
            $this->block('home-blog', $this->titled($sections['blog'], true)),
            $this->block('home-over', [
                'titel' => $about['title'], 'tekst' => $about['text'], 'linktekst' => $about['linkLabel'],
                'link' => $about['href'] === '' ? '' : $this->link($about['href']),
                'foto' => $this->context->photos->id($about['image']),
            ]),
        ];
        if ($slides === []) {
            $this->context->report->warn('Homepage niet gevonden of leeg: de homepage is niet geïmporteerd.');

            return [];
        }
        try {
            return $this->blocks->validate($blocks, true);
        } catch (Throwable $failure) {
            $this->context->report->warn("Blokken van de homepage niet geldig: {$failure->getMessage()}");

            return [];
        }
    }

    /**
     * @param  array{title: string, subtitle: string, button: string}  $section
     * @return array<string, string>
     */
    private function titled(array $section, bool $withButton): array
    {
        $data = ['titel' => $section['title'], 'subtitel' => $section['subtitle']];
        if ($withButton) {
            $data['knoptekst'] = $section['button'];
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function block(string $type, array $data): array
    {
        return ['id' => BlockValidator::newId(), 'type' => $type, 'style' => BlockCatalog::defaultStyle($type), 'data' => $data];
    }

    /**
     * The library ids of the slide photos, one per slide in the order of the slides (the slider matches photos to
     * slides by position). A video slide without a photo of its own gets the still image of its video. The list stops
     * at the first slide that has no photo at all (the rest would shift), with a warning.
     *
     * @param  list<array{image: string|null, video?: string}>  $slides
     * @return list<string>
     */
    private function photos(array $slides): array
    {
        $ids = [];
        foreach ($slides as $position => $slide) {
            $id = $this->context->photos->id($slide['image']);
            if ($id === null && ($slide['video'] ?? '') !== '') {
                $id = $this->context->photos->poster($slide['video']);
            }
            if ($id === null) {
                if ($this->context->photos->downloads()) {
                    $this->context->report->warn('Homepage: dia '.($position + 1).' heeft geen bruikbare foto; de foto\'s vanaf die dia zijn niet overgenomen.');
                }

                break;
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * A homepage link as a path on the new site. The old filter links (`/reis/?trip_destination=12`) get the slug of
     * the destination or trip type instead of the old term id.
     */
    private function link(string $href): string
    {
        $local = $this->context->html->link($href);
        if (! str_starts_with($local, '/reis/?')) {
            return $local;
        }
        parse_str(substr($local, strlen('/reis/?')), $query);
        $result = [];
        foreach (['trip_destination' => 'bestemming', 'trip_type' => 'type'] as $old => $new) {
            $legacyId = $query[$old] ?? null;
            $slug = is_numeric($legacyId) ? TripCategory::query()->where('legacy_term', (int) $legacyId)->value('slug') : null;
            if (is_string($slug)) {
                $result[$new] = $slug;
            }
        }
        if (($query['trip_new'] ?? null) === '1') {
            $result['nieuw'] = '1';
        }

        return $result === [] ? '/reis/' : '/reis/?'.http_build_query($result);
    }
}
