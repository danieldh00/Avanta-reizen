<?php

namespace App\Domains\Import;

use DOMElement;
use Symfony\Component\DomCrawler\Crawler;

/**
 * One page of the old WordPress site, read with CSS selectors: the parts every page has (header, introduction,
 * content, meta data, gallery). The page types build on this in WordPressPages.
 */
final class WordPressPage
{
    public readonly Crawler $root;

    public function __construct(string $html)
    {
        $this->root = new Crawler($html);
    }

    /** The clean text of the first match, or ''. */
    public function text(string $selector, ?Crawler $within = null): string
    {
        $node = ($within ?? $this->root)->filter($selector);

        return $node->count() === 0 ? '' : ImportText::line($node->first()->text('', false));
    }

    /** An attribute of the first match, or null. */
    public function attr(string $selector, string $attribute, ?Crawler $within = null): ?string
    {
        $node = ($within ?? $this->root)->filter($selector);
        $value = $node->count() === 0 ? null : $node->first()->attr($attribute);

        return $value === null || trim($value) === '' ? null : trim($value);
    }

    /** The inner HTML of the first match, or ''. */
    public function html(string $selector): string
    {
        $node = $this->root->filter($selector);

        return $node->count() === 0 ? '' : trim($node->first()->html(''));
    }

    /** The WordPress id from the body class (postid-12, page-id-12 or term-12), or null. */
    public function legacyId(): ?int
    {
        $class = $this->attr('body', 'class') ?? '';

<<<<<<< HEAD
        return preg_match('/\b(?:postid|page-id|term|category|tag)-(\d+)\b/', $class, $match) === 1 ? (int) $match[1] : null;
=======
        return preg_match('/\b(?:postid|page-id|term)-(\d+)\b/', $class, $match) === 1 ? (int) $match[1] : null;
>>>>>>> d6fc1b6affce09f6c19dc143b39ccfb89eeb04af
    }

    /** The page title: the header title, else the first h1. */
    public function title(): string
    {
        $title = $this->text('.page-header__title');

        return $title !== '' ? $title : $this->text('h1');
    }

    public function pretitle(): string
    {
        return $this->text('.page-header__pretitle');
    }

    public function introduction(): string
    {
        return $this->text('.page-introduction');
    }

    /** The photo behind the header (CSS background), or null. */
    public function headerImage(): ?string
    {
        return ImportText::backgroundUrl($this->attr('.page-header__image', 'style'));
    }

    /** The raw HTML of the content (cleaned later by ImportedHtml). */
    public function content(): string
    {
        $content = $this->html('.page-content');

        return $content !== '' ? $content : $this->html('.page-content__text');
    }

    public function meta(string $property): ?string
    {
        return $this->attr('meta[property="'.$property.'"]', 'content');
    }

    /**
     * The photo gallery under the content (section page-gallery).
     *
     * @return array{title: string, subtitle: string, images: list<array{url: string, alt: string}>}
     */
    public function gallery(): array
    {
        $section = $this->root->filter('.page-gallery');
        if ($section->count() === 0) {
            return ['title' => '', 'subtitle' => '', 'images' => []];
        }
        $images = [];
        foreach ($section->first()->filter('img') as $image) {
            if (! $image instanceof DOMElement) {
                continue;
            }
            $source = trim($image->getAttribute('src'));
            if ($source !== '') {
                $images[] = ['url' => $source, 'alt' => ImportText::line($image->getAttribute('alt'))];
            }
        }

        return [
            'title' => $this->text('.section__title', $section->first()),
            'subtitle' => $this->text('.section__subtitle', $section->first()),
            'images' => $images,
        ];
    }

    /**
     * The addresses of all links that match.
     *
     * @return list<string>
     */
    public function links(string $selector, ?Crawler $within = null): array
    {
        $links = [];
        foreach (($within ?? $this->root)->filter($selector) as $link) {
            $href = $link instanceof DOMElement ? trim($link->getAttribute('href')) : '';
            if ($href !== '') {
                $links[] = $href;
            }
        }

        return $links;
    }
}
