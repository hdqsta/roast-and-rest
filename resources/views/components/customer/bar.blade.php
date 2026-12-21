@props(['title', 'back' => null])

{{-- Bar atas layar pelanggan (mockup: Bar di Customer.jsx). --}}
<header {{ $attributes->merge(['class' => 'bar']) }}>
    @if ($back)
        <a href="{{ $back }}" wire:navigate class="icon-btn -ml-2" aria-label="Kembali">
            <x-customer.icon name="back" />
        </a>
    @endif
    <h1 class="bar-title">{{ $title }}</h1>
    {{ $slot }}
</header>
