{{-- Plain-text version of the mail layout: the organisation name above and the footer text below. The lines come as
     Markdown with visitor text escaped; here they are read as they are, so the escapes and marks go. --}}
@inject('mailLayout', 'App\Domains\Mail\MailLayout')
<x-mail::layout>
<x-slot:header>
{{ $mailLayout->organisationName() }}
</x-slot:header>

{!! \App\Domains\Mail\MailText::unescape((string) $slot) !!}

@isset($subcopy)
<x-slot:subcopy>
{{ $subcopy }}
</x-slot:subcopy>
@endisset

<x-slot:footer>
{{ implode("\n", $mailLayout->footerLines()) }}
</x-slot:footer>
</x-mail::layout>
