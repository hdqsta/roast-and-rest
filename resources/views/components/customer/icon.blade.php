@props(['name', 'size' => 20])

@php
    // Ikon garis dari mockup/src/ui.jsx
    $paths = [
        'plus' => 'M12 5v14M5 12h14',
        'minus' => 'M5 12h14',
        'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v6M14 11v6',
        'close' => 'M6 6l12 12M18 6L6 18',
        'check' => 'M5 12.5l4.5 4.5L19 7.5',
        'back' => 'M15 5l-7 7 7 7',
        'grip' => 'M9 6h.01M15 6h.01M9 12h.01M15 12h.01M9 18h.01M15 18h.01',
        'cart' => 'M4 5h2l2 11h10l2-8H7M10 20h.01M17 20h.01',
        'chevron' => 'M9 5l7 7-7 7',
    ];
@endphp

<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" {{ $attributes }}>
    <path d="{{ $paths[$name] }}" />
</svg>
