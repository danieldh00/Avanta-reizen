<?php

namespace App\Domains\Mail;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Formatted text as plain text, for the text version of a mail: a blank line between paragraphs, list items and table
 * rows on their own line, and a link as "text (address)". Works on HTML that HtmlSanitizer cleaned.
 */
final class RichTextAsText
{
    /** Elements with a blank line before and after them. */
    private const BLOCKS = ['p', 'h2', 'h3', 'h4', 'h5', 'ul', 'ol', 'blockquote', 'figure', 'figcaption', 'table', 'hr'];

    public static function convert(string $html): string
    {
        $body = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8')->body;
        $text = $body === null ? '' : self::children($body);
        $text = (string) preg_replace(['/[ \t]*\n[ \t]*/u', '/\n{3,}/'], ["\n", "\n\n"], $text);

        return trim($text);
    }

    private static function children(Node $parent): string
    {
        $text = '';
        foreach ($parent->childNodes as $child) {
            $text .= self::node($child);
        }

        return $text;
    }

    private static function node(Node $node): string
    {
        if ($node instanceof Text) {
            return (string) preg_replace('/\s+/u', ' ', $node->data);
        }
        if (! $node instanceof Element) {
            return '';
        }
        $name = strtolower($node->localName);
        $content = self::children($node);

        return match (true) {
            $name === 'br' => "\n",
            $name === 'img' => trim((string) $node->getAttribute('alt')),
            $name === 'a' => self::link(trim($content), (string) $node->getAttribute('href')),
            $name === 'li' => "\n".self::marker($node).trim($content),
            $name === 'tr' => "\n".trim($content),
            $name === 'td', $name === 'th' => trim($content).'  ',
            in_array($name, self::BLOCKS, true) => "\n\n".trim($content)."\n\n",
            default => $content,
        };
    }

    private static function link(string $text, string $address): string
    {
        $shown = (string) preg_replace('/^(mailto|tel):/i', '', $address);

        return $shown === '' || $shown === $text ? $text : ($text === '' ? $shown : $text.' ('.$shown.')');
    }

    /** "- " in a list with bullets, "1. " in a numbered one. */
    private static function marker(Element $item): string
    {
        $list = $item->parentNode;
        if (! $list instanceof Element || strtolower($list->localName) !== 'ol') {
            return '- ';
        }
        $number = 1;
        for ($before = $item->previousElementSibling; $before !== null; $before = $before->previousElementSibling) {
            $number++;
        }

        return $number.'. ';
    }
}
