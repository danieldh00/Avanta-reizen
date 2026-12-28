{{-- Formatted text of office in the plain-text version: paragraphs and list items on their own line, links with their address. --}}
@props(['html'])
{{ \App\Domains\Mail\MailText::escape(\App\Domains\Mail\RichTextAsText::convert((string) $html)) }}
