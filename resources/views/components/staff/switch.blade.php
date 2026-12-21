@props(['on', 'label', 'onText' => 'Tersedia', 'offText' => 'Habis'])

{{-- Saklar ala mockup (Kedai.jsx, Kelola menu). --}}
<button type="button" role="switch" aria-checked="{{ $on ? 'true' : 'false' }}" aria-label="{{ $label }}: {{ $on ? $onText : $offText }}" {{ $attributes->merge(['class' => 'switch']) }}>
    <span class="switch-track" aria-hidden="true"><span class="switch-knob"></span></span>
    <span class="switch-label">{{ $on ? $onText : $offText }}</span>
</button>
