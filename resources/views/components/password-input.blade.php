{{-- Kolom kata sandi dengan tombol lihat/sembunyikan. Posisi pakai inline style supaya tidak perlu build CSS ulang. --}}
<div x-data="{ show: false }" style="position: relative">
    {{-- wire:ignore.self: pilihan lihat/sembunyikan tidak direset saat Livewire merender ulang (mis. kata sandi salah). --}}
    <input wire:ignore.self type="password" x-bind:type="show ? 'text' : 'password'" autocapitalize="none" spellcheck="false" {{ $attributes->merge(['class' => 'input']) }} style="padding-right: 3.25rem">
    <button type="button" class="icon-btn" style="position: absolute; right: 2px; top: 50%; width: 44px; height: 44px; transform: translateY(-50%)"
        x-on:click="show = ! show" aria-label="Tampilkan kata sandi" x-bind:aria-label="show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z" />
            <circle cx="12" cy="12" r="3" />
            <path x-show="show" x-cloak d="M4 4l16 16" />
        </svg>
    </button>
</div>
