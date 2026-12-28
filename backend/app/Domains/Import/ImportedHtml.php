<?php

namespace App\Domains\Import;

use App\Domains\Pages\Blocks\BlockValidator;
use App\Support\Html\HtmlSanitizer;
use DOMElement;
use Masterminds\HTML5;

/**
 * Turns content HTML of the old site into HTML for the new tables: links to the site become paths on the site (files in
 * the uploads keep their address), photos are taken into the library and point at a variant there (a photo that
 * cannot be taken in is dropped), then HtmlSanitizer cleans the rest. An embedded YouTube video becomes a link (clean)
 * or a part of its own (parts, for pages that are built from blocks); any other embedded page is left out with a
 * warning.
 */
class ImportedHtml
{
    /** Elements that only group content: around a video they are dropped instead of split in two. */
    private const GROUPS = ['div', 'section', 'article', 'figure', 'main', 'span'];

    public function __construct(
        private readonly WordPressSite $site,
        private readonly PhotoImporter $photos,
        private readonly HtmlSanitizer $sanitizer,
        private readonly ImportReport $report,
    ) {}

    /**
     * The cleaned HTML as one text; a YouTube video in it becomes a link to that video.
     *
     * @param  string  $where  name of the page, for the warnings
     */
    public function clean(string $html, string $where): string
    {
        $wrapper = $this->rewritten($html, $where);
        if ($wrapper === null) {
            return '';
        }
        foreach (iterator_to_array($wrapper->getElementsByTagName('iframe')) as $frame) {
            $link = $frame->ownerDocument?->createElement('a', 'Bekijk de video');
            if ($link !== null) {
                $link->setAttribute('href', 'https://www.youtube.com/watch?v='.$frame->getAttribute('data-video'));
                $frame->parentNode?->replaceChild($link, $frame);
                if (! in_array(self::name($link->parentNode), ['p', 'li', 'td', 'h2', 'h3', 'h4'], true)) {
                    $paragraph = $link->ownerDocument?->createElement('p');
                    if ($paragraph !== null) {
                        $link->parentNode?->replaceChild($paragraph, $link);
                        $paragraph->appendChild($link);
                    }
                }
            }
        }

        return $this->sanitizer->clean(self::html($wrapper->childNodes));
    }

    /**
     * The cleaned HTML in parts, split at its YouTube videos: text before, the video, text after. Without a video that
     * is one text (or nothing).
     *
     * @return list<array{html: string}|array{video: string, title: string}>
     */
    public function parts(string $html, string $where): array
    {
        $wrapper = $this->rewritten($html, $where);
        $parts = [];
        $text = '';
        foreach ($wrapper === null ? [] : self::split($wrapper) as $piece) {
            if (is_string($piece)) {
                $text .= $piece;

                continue;
            }
            $parts[] = ['html' => $this->sanitizer->clean($text)];
            $parts[] = $piece;
            $text = '';
        }
        $parts[] = ['html' => $this->sanitizer->clean($text)];

        return array_values(array_filter($parts, fn (array $part): bool => isset($part['video']) || trim(str_replace('&nbsp;', ' ', strip_tags($part['html'], '<img>'))) !== ''));
    }

    /** The parsed HTML with links and photos rewritten and only YouTube iframes left (their id in data-video). */
    private function rewritten(string $html, string $where): ?DOMElement
    {
        if (trim($html) === '') {
            return null;
        }
        $parser = new HTML5(['disable_html_ns' => true]);
        $fragment = $parser->loadHTMLFragment($html);
        $document = $fragment->ownerDocument;
        if ($document === null) {
            return null;
        }
        $wrapper = $document->createElement('div');
        $wrapper->appendChild($fragment);
        foreach (iterator_to_array($wrapper->getElementsByTagName('a')) as $link) {
            $link->setAttribute('href', $this->link($link->getAttribute('href')));
        }
        foreach (iterator_to_array($wrapper->getElementsByTagName('img')) as $image) {
            $this->photo($image);
        }
        foreach (iterator_to_array($wrapper->getElementsByTagName('iframe')) as $frame) {
            $video = BlockValidator::youtubeId(trim($frame->getAttribute('src')));
            if ($video === '') {
                $host = (string) parse_url($frame->getAttribute('src'), PHP_URL_HOST);
                $this->report->warn("{$where}: ingesloten pagina van ".($host === '' ? 'onbekende herkomst' : $host).' niet overgenomen.', true);
                $frame->parentNode?->removeChild($frame);

                continue;
            }
            $frame->setAttribute('data-video', $video);
        }

        return $wrapper;
    }

    /**
     * The content of an element as pieces of HTML and videos in order. Elements around a video are opened: a grouping
     * element disappears, any other (a paragraph, a list) is closed before the video and opened again after it.
     *
     * @return list<string|array{video: string, title: string}>
     */
    private static function split(DOMElement $element): array
    {
        $pieces = [];
        foreach ($element->childNodes as $child) {
            if (! $child instanceof DOMElement || ($child->tagName !== 'iframe' && $child->getElementsByTagName('iframe')->length === 0)) {
                $pieces[] = self::html([$child]);
            } elseif ($child->tagName === 'iframe') {
                $pieces[] = ['video' => $child->getAttribute('data-video'), 'title' => mb_substr(ImportText::line(html_entity_decode($child->getAttribute('title'), ENT_QUOTES | ENT_HTML5)), 0, 200)];
            } else {
                array_push($pieces, ...self::reopened($child));
            }
        }

        return $pieces;
    }

    /**
     * @return list<string|array{video: string, title: string}>
     */
    private static function reopened(DOMElement $element): array
    {
        $pieces = self::split($element);
        $tag = strtolower($element->tagName);
        if (in_array($tag, self::GROUPS, true)) {
            return $pieces;
        }
        $result = [];
        $text = '';
        foreach ([...$pieces, null] as $piece) {
            if (is_string($piece)) {
                $text .= $piece;

                continue;
            }
            if (trim($text) !== '') {
                $result[] = "<{$tag}>{$text}</{$tag}>";
            }
            $text = '';
            if ($piece !== null) {
                $result[] = $piece;
            }
        }

        return $result;
    }

    /**
     * @param  iterable<\DOMNode>  $nodes
     */
    private static function html(iterable $nodes): string
    {
        $parser = new HTML5(['disable_html_ns' => true]);
        $html = '';
        foreach ($nodes as $node) {
            $html .= $parser->saveHTML($node);
        }

        return $html;
    }

    private static function name(?\DOMNode $node): string
    {
        return $node instanceof DOMElement ? strtolower($node->tagName) : '';
    }

    /** A link to the site as a path (uploads keep their full address), anything else unchanged. */
    public function link(string $href): string
    {
        $href = trim($href);
        if (! $this->site->linksHere($href)) {
            return $href;
        }
        $path = (string) parse_url($href, PHP_URL_PATH);
        if (str_starts_with($path, '/app/uploads/')) {
            return $this->site->url($path);
        }
        $absolute = $href;
        $query = parse_url($absolute, PHP_URL_QUERY);
        $fragment = parse_url($absolute, PHP_URL_FRAGMENT);

        return ($path === '' ? '/' : $path).(is_string($query) ? '?'.$query : '').(is_string($fragment) ? '#'.$fragment : '');
    }

    private function photo(DOMElement $image): void
    {
        $image->removeAttribute('srcset');
        $image->removeAttribute('sizes');
        $url = $this->photos->inlineUrl($image->getAttribute('src'), ImportText::line($image->getAttribute('alt')));
        if ($url === null) {
            $image->parentNode?->removeChild($image);

            return;
        }
        $image->setAttribute('src', $url);
    }
}
