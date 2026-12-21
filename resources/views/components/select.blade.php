@props([
    // [['value' => '', 'label' => 'Semua'], ['heading' => 'Menu per kategori'], ['value' => '3', 'label' => 'Western'], ...]
    'options',
    'model',
    'live' => false,
    'id' => null,
    'placeholder' => 'Pilih',
    'label' => null,
])

@php
    $choices = array_values(array_filter($options, fn ($o) => array_key_exists('value', $o)));
    $uid = 'sel-'.uniqid();
@endphp

{{--
    Dropdown bertema pengganti <select>: daftar pilihan <select> digambar sistem operasi, jadi warnanya tidak bisa diatur.
    Terikat ke properti Livewire lewat entangle. Keyboard: panah atas/bawah, Enter/Spasi pilih, Esc tutup, huruf lompat.
--}}
<div {{ $attributes->merge(['class' => 'relative']) }}
    x-data="{
        open: false,
        value: $wire.entangle(@js($model), @js((bool) $live)),
        choices: @js($choices),
        active: -1,
        get label() {
            const hit = this.choices.find(c => String(c.value) === String(this.value ?? ''));
            return hit ? hit.label : @js($placeholder);
        },
        show() {
            this.open = true;
            this.active = Math.max(0, this.choices.findIndex(c => String(c.value) === String(this.value ?? '')));
            this.$nextTick(() => this.$refs.list?.querySelector(`[data-i='${this.active}']`)?.scrollIntoView({ block: 'nearest' }));
        },
        pick(i) {
            this.value = this.choices[i].value;
            this.open = false;
            this.$refs.button.focus();
        },
        move(step) {
            if (!this.open) return this.show();
            this.active = (this.active + step + this.choices.length) % this.choices.length;
            this.$refs.list.querySelector(`[data-i='${this.active}']`)?.scrollIntoView({ block: 'nearest' });
        },
        jump(key) {
            const i = this.choices.findIndex(c => c.label.toLowerCase().startsWith(key.toLowerCase()));
            if (i >= 0) { this.active = i; if (!this.open) this.pick(i); }
        },
    }"
    x-on:keydown.escape="open = false"
    x-on:click.outside="open = false">
    <button type="button" x-ref="button" @if ($id) id="{{ $id }}" @endif @if ($label) aria-label="{{ $label }}" @endif class="input select-btn"
        aria-haspopup="listbox" aria-controls="{{ $uid }}" x-bind:aria-expanded="open"
        x-bind:aria-activedescendant="open ? '{{ $uid }}-' + active : null"
        x-on:click="open ? open = false : show()"
        x-on:keydown.arrow-down.prevent="move(1)"
        x-on:keydown.arrow-up.prevent="move(-1)"
        x-on:keydown.enter.prevent="open ? pick(active) : show()"
        x-on:keydown.space.prevent="open ? pick(active) : show()"
        x-on:keydown.tab="open = false"
        x-on:keydown="if ($event.key.length === 1 && $event.key !== ' ') jump($event.key)">
        <span class="truncate" x-text="label">{{ collect($choices)->firstWhere('value', '')['label'] ?? $placeholder }}</span>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="shrink-0 transition-transform" x-bind:class="open && 'rotate-180'"><path d="M6 9l6 6 6-6" /></svg>
    </button>

    <ul id="{{ $uid }}" x-ref="list" x-show="open" x-cloak role="listbox" class="select-list"
            x-transition.opacity.duration.120ms>
            @php $i = 0; @endphp
            @foreach ($options as $option)
                @if (isset($option['heading']))
                    <li role="presentation" class="select-heading">{{ $option['heading'] }}</li>
                @else
                    <li role="option" id="{{ $uid }}-{{ $i }}" data-i="{{ $i }}" class="select-option"
                        @if (! empty($option['indent'])) data-indent @endif
                        x-bind:aria-selected="String(value ?? '') === @js((string) $option['value'])"
                        x-bind:data-active="active === {{ $i }}"
                        x-on:mouseenter="active = {{ $i }}"
                        x-on:click="pick({{ $i }})">
                        <span class="truncate">{{ $option['label'] }}</span>
                        <svg class="select-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5" /></svg>
                    </li>
                    @php $i++; @endphp
                @endif
            @endforeach
        </ul>
</div>
