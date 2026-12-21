@props(['title', 'close', 'width' => 'sm:max-w-lg'])

{{-- Modal staf. $close = nama properti Livewire yang menyembunyikan modal. --}}
<div class="modal-wrap" role="dialog" aria-modal="true" aria-label="{{ $title }}" x-data x-on:keydown.escape.window="$wire.set('{{ $close }}', false)">
    <button type="button" class="scrim" aria-label="Tutup" wire:click="$set('{{ $close }}', false)"></button>
    <div {{ $attributes->merge(['class' => 'modal '.$width]) }}>
        <div class="modal-head">
            <h2 class="modal-title">{{ $title }}</h2>
            <button type="button" class="icon-btn -mr-2" aria-label="Tutup" wire:click="$set('{{ $close }}', false)">
                <x-customer.icon name="close" />
            </button>
        </div>
        {{ $slot }}
    </div>
</div>
