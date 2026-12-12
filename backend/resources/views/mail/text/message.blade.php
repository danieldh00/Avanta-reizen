{{-- Plain-text version of the mail layout: the organisation name above and the footer text below. --}}
@inject('mailLayout', 'App\Domains\Mail\MailLayout')
<x-mail::layout>
<x-slot:header>
{{ $mailLayout->organisationName() }}
</x-slot:header>

{{ $slot }}

@isset($subcopy)
<x-slot:subcopy>
{{ $subcopy }}
</x-slot:subcopy>
@endisset

<x-slot:footer>
{{ implode("\n", $mailLayout->footerLines()) }}
</x-slot:footer>
</x-mail::layout>
