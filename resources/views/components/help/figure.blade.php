{{-- A screenshot in the help (public/help/{name}.webp). `phone` for the narrow portrait shots. --}}
@props(['name', 'alt', 'phone' => false])
<figure @class(['help-figure', 'help-figure--phone' => $phone])>
    <img src="{{ asset('help/'.$name.'.webp') }}" alt="{{ $alt }}" loading="lazy" decoding="async"
         width="{{ $phone ? 780 : 1800 }}" height="{{ $phone ? 1688 : 1125 }}">
    @if (trim($slot) !== '')
        <figcaption>{{ $slot }}</figcaption>
    @endif
</figure>
