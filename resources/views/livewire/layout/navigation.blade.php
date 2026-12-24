<?php

use App\Livewire\Actions\Logout;

$logout = function (Logout $logout) {
    $logout();

    $this->redirect(route('login'), navigate: true);
};

?>

@php
    $user = auth()->user();
    $links = array_filter([
        ['dashboard', 'Dashboard', true],
        ['staff.cashier', 'Kasir', $user->hasRole(\App\Enums\UserRole::Admin, \App\Enums\UserRole::Cashier)],
        ['staff.bar', 'Bar Station', $user->hasRole(\App\Enums\UserRole::Admin, \App\Enums\UserRole::Bar)],
        ['staff.delivery', 'Antar', true],
        ['staff.stock', 'Stok', $user->hasRole(\App\Enums\UserRole::Admin, \App\Enums\UserRole::Cashier, \App\Enums\UserRole::Bar)],
        ['staff.products', 'Menu Produk', $user->isAdmin()],
        ['staff.modifiers', 'Varian Modifier', $user->isAdmin()],
        ['staff.tables', 'Meja & QR', $user->isAdmin()],
        ['staff.users', 'Akun Staff', $user->isAdmin()],
    ], fn (array $link): bool => $link[2]);
@endphp

{{--
    Desktop (>= 1200px): satu baris sesuai mockup, garis menu aktif bergeser saat halaman berganti.
    Layar lebih sempit: tombol Menu membuka sidebar dari kiri.
    Nav dipertahankan antar halaman (@persist), jadi menu aktif disinkronkan dari URL.
--}}
<div class="sticky top-0 z-30 bg-paper"
    x-data="{
        open: false,
        x: 0,
        w: 0,
        ready: false,
        sync() {
            const here = location.pathname.replace(/\/$/, '');
            let active = null;
            this.$root.querySelectorAll('[data-nav-link]').forEach(a => {
                const on = new URL(a.href).pathname.replace(/\/$/, '') === here;
                on ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current');
                if (on && a.classList.contains('topnav-link')) active = a;
            });
            if (!active) { this.w = 0; return; }
            // Ukuran sub-pixel relatif ke daftar menu (ikut posisi scroll-nya).
            const list = active.closest('.topnav-links');
            const r = active.getBoundingClientRect();
            this.x = r.left - list.getBoundingClientRect().left + list.scrollLeft;
            this.w = r.width;
        },
    }"
    x-init="sync(); (document.fonts?.ready ?? Promise.resolve()).then(() => { sync(); requestAnimationFrame(() => ready = true) })"
    x-on:livewire:navigated.window="open = false; sync()"
    x-on:resize.window.debounce.150ms="sync()"
    x-on:keydown.escape.window="open = false">
    <nav class="topnav" aria-label="Navigasi staf">
        <a href="{{ route('dashboard') }}" wire:navigate class="topnav-brand" aria-label="{{ config('payment.manual.merchant_name') }}, ke dashboard">
            <img src="{{ asset('img/symbol.svg') }}" alt="" width="44" height="44" class="h-11 w-11 shrink-0 object-contain">
            <span class="grid leading-none" aria-hidden="true">
                <span class="topnav-word">Roast &amp; Rest</span>
                <span class="topnav-sub">COFFEE HOUSE</span>
            </span>
        </a>

        <ul class="topnav-links">
            @foreach ($links as [$route, $label])
                <li>
                    <a href="{{ route($route) }}" wire:navigate.hover data-nav-link class="topnav-link" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endforeach
            <li class="topnav-bar" aria-hidden="true" x-cloak x-bind:class="ready && 'is-ready'" x-bind:style="`transform: translateX(${x}px) scaleX(${w})`"></li>
        </ul>

        <div class="topnav-user">
            <a href="{{ route('profile') }}" wire:navigate class="topnav-me">
                <span>{{ $user->name }}</span>
                <span>{{ $user->roleLabel() }}</span>
            </a>
            <button type="button" wire:click="logout" class="topnav-out">Keluar</button>
        </div>

        <button type="button" class="topnav-burger" aria-controls="staff-drawer" x-bind:aria-expanded="open" x-on:click="open = true">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
            Menu
        </button>
    </nav>

    <div class="drawer-scrim" x-cloak x-show="open" x-transition.opacity x-on:click="open = false"></div>

    <aside id="staff-drawer" class="drawer" x-bind:class="open && 'is-open'" aria-label="Menu staf" x-trap.noscroll="open">
        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('profile') }}" wire:navigate class="drawer-me" x-on:click="open = false">
                <span class="font-bold">{{ $user->name }}</span>
                <span class="text-sm text-muted">{{ $user->roleLabel() }}</span>
            </a>
            <button type="button" class="icon-btn" aria-label="Tutup menu" x-on:click="open = false">
                <x-customer.icon name="close" />
            </button>
        </div>

        <ul class="mt-4 grid gap-1">
            @foreach ($links as [$route, $label])
                <li>
                    <a href="{{ route($route) }}" wire:navigate data-nav-link class="drawer-link" x-on:click="open = false" @if (request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <button type="button" wire:click="logout" class="btn btn-secondary btn-block mt-auto">Keluar</button>
    </aside>
</div>
