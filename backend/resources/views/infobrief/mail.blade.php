{{-- The infobrief: greeting, the trip and the formatted text of office (already cleaned when it was saved). --}}
<x-mail::message>
# {{ $greeting }}

@isset($intro)
{{ $intro }}

@endisset
**Reis:** {{ $tripTitle }}  
**Vertrek:** {{ $tripDeparture }}

<x-mail::rich :html="$bodyHtml" />
</x-mail::message>
