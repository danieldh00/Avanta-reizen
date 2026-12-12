{{-- The layout of every mail of the app (Instellingen > E-mail > Mail-opmaak): the logo, a title bar in the chosen
     colour and the footer text. The logo is a cid: reference; SettingsTransport attaches the image when it sends. --}}
@inject('mailLayout', 'App\Domains\Mail\MailLayout')
<x-mail::layout>
<x-slot:header>
<tr>
<td class="header">
<img src="cid:{{ App\Domains\Mail\MailLayout::LOGO_NAME }}" width="140" height="82" alt="{{ $mailLayout->organisationName() }}" style="border: 0; display: inline-block;">
</td>
</tr>
<tr>
<td align="center">
<table class="inner-body" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td style="background-color: {{ $mailLayout->headerColor() }}; color: #ffffff; font-size: 18px; font-weight: bold; padding: 14px 32px;">{{ $mailLayout->organisationName() }}</td>
</tr>
</table>
</td>
</tr>
</x-slot:header>

{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
<p>{!! collect($mailLayout->footerLines())->map(fn (string $line): string => e($line))->implode('<br>') !!}</p>
</td>
</tr>
</table>
</td>
</tr>
</x-slot:footer>
</x-mail::layout>
