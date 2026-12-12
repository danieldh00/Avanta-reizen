<?php

namespace App\Domains\Import;

use App\Support\Html\HtmlSanitizer;
use DOMElement;
use Masterminds\HTML5;

/**
 * Turns content HTML of the old site into HTML for the new tables: links to the site become paths on the site (files in
 * the uploads keep their address), photos are taken into the library and point at a variant there (a photo that
 * cannot be taken in is dropped), then HtmlSanitizer cleans the rest.
 */
class ImportedHtml
{
    public function __construct(
        private readonly WordPressSite $site,
        private readonly PhotoImporter $photos,
        private readonly HtmlSanitizer $sanitizer,
    ) {}

    public function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $parser = new HTML5(['disable_html_ns' => true]);
        $fragment = $parser->loadHTMLFragment($html);
        $document = $fragment->ownerDocument;
        if ($document === null) {
            return $this->sanitizer->clean($html);
        }
        $wrapper = $document->createElement('div');
        $wrapper->appendChild($fragment);
        foreach (iterator_to_array($wrapper->getElementsByTagName('a')) as $link) {
            $link->setAttribute('href', $this->link($link->getAttribute('href')));
        }
        foreach (iterator_to_array($wrapper->getElementsByTagName('img')) as $image) {
            $this->photo($image);
        }
        $rewritten = '';
        foreach ($wrapper->childNodes as $child) {
            $rewritten .= $parser->saveHTML($child);
        }

        return $this->sanitizer->clean($rewritten);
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
