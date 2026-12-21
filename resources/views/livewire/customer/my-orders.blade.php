@php
    $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.');
    $statusText = fn ($order) => $order->needs_review ? 'Perlu verifikasi kasir' : $order->order_status->label();
    $items = fn ($order) => $order->items->map(fn ($i) => $i->quantity.'× '.$i->product_name)->join(', ');
@endphp

{{-- Token dari browser dikirim sekali saat halaman dibuka; daftar lalu diperbarui tiap 10 detik selama ada pesanan aktif. --}}
<div class="flex flex-1 flex-col pb-28"
    x-data
    x-init="const saved = guestOrders.today(); if (saved.length) $wire.sync(saved); guestOrders.add(@js($tokens))">
    @if ($watching)
        <span wire:poll.10s hidden></span>
    @endif

    <x-customer.bar title="Pesanan saya" :back="session('table_id') ? route('customer.menu') : null" />

    <div class="grid gap-6 p-4">
        <section aria-labelledby="today-title" class="grid gap-3">
            <h2 id="today-title" class="sub mt-0">Hari ini</h2>

            @forelse ($orders as $order)
                <a wire:key="mine-{{ $order->id }}" href="{{ route('customer.order.status', $order->public_token) }}" wire:navigate class="line hover:bg-paper-2">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="line-name">{{ $order->customer_name ?? 'Pesanan' }}, Meja {{ $order->table->number ?? '-' }}</p>
                        <span class="text-sm text-muted tabular-nums">{{ $order->created_at->format('H:i') }}</span>
                    </div>
                    <p class="line-mods">{{ $items($order) }}</p>
                    <div class="flex items-center justify-between gap-3">
                        <span @class(['pill', 'pill-accent' => $order->order_status === \App\Enums\OrderStatus::Ready])>{{ $statusText($order) }}</span>
                        <span class="font-bold tabular-nums">{{ $rp($order->total_amount) }}</span>
                    </div>
                </a>
            @empty
                <p class="text-ink-2">Belum ada pesanan dari HP ini hari ini.</p>
            @endforelse
        </section>

        <section aria-labelledby="lookup-title" class="grid gap-2">
            <h2 id="lookup-title" class="sub mt-0">Punya nomor order?</h2>
            <p class="text-sm text-muted">Cek status pesanan pakai nomor di struk, misalnya kalau kamu pindah HP.</p>
            <form wire:submit="findOrder" class="flex gap-2">
                <label class="flex-1">
                    <span class="sr-only">Nomor order</span>
                    <input type="text" wire:model="lookup" class="input" placeholder="ORD-261126-AB12X" autocapitalize="characters" spellcheck="false" maxlength="25">
                </label>
                <button type="submit" class="btn btn-secondary">Cek</button>
            </form>
            <x-input-error :messages="$errors->get('lookup')" />

            @if ($found)
                {{-- Hasil pencarian tanpa nama pemesan: nomor order bisa dimiliki siapa saja yang memegang struk. --}}
                <div class="line" role="status">
                    <div class="flex items-baseline justify-between gap-3">
                        <p class="line-name tabular-nums">{{ $found->order_number }}</p>
                        <span class="text-sm text-muted tabular-nums">{{ $found->created_at->format('d/m H:i') }}</span>
                    </div>
                    <p class="line-mods">{{ $items($found) }}</p>
                    <div class="flex items-center justify-between gap-3">
                        <span class="pill">{{ $statusText($found) }}</span>
                        <span class="font-bold tabular-nums">{{ $rp($found->total_amount) }}</span>
                    </div>
                </div>
            @endif
        </section>
    </div>

    @if (session('table_id'))
        <div class="dock">
            <a href="{{ route('customer.menu') }}" wire:navigate class="btn btn-primary btn-block">Tambah pesanan</a>
        </div>
    @endif
</div>
