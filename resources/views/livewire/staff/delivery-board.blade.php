@use('App\Enums\OrderStatus')

<div wire:poll.5s>
    <div class="page-head">
        <div>
            <h1 class="page-title">Antar pesanan</h1>
            <p class="page-lead">Pesanan yang sudah dibayar, paling lama menunggu di atas. Tekan "Sudah diantar" setelah sampai di meja.</p>
        </div>
        @if ($canCloseAll && $waiting->isNotEmpty())
            <button type="button" wire:click="closeAll" wire:confirm="Tandai {{ $waiting->count() }} pesanan di daftar ini sebagai sudah diantar? Biasanya dipakai saat tutup toko." class="btn btn-secondary btn-sm">
                Tandai semua selesai
            </button>
        @endif
    </div>

    <x-staff.flash />

    @if ($waiting->isEmpty())
        <div class="panel p-8 text-center">
            <p class="empty-title">Tidak ada yang perlu diantar.</p>
            <p class="mt-1 text-muted">Pesanan yang sudah dibayar muncul di sini otomatis.</p>
        </div>
    @else
        <div class="grid items-start gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($waiting as $order)
                @php $mins = (int) $order->paid_at?->diffInMinutes(now()); @endphp
                <article wire:key="deliver-{{ $order->id }}" class="ocard" aria-label="Meja {{ $order->table->number ?? '-' }}, {{ $order->customer_name }}">
                    <header class="ocard-head">
                        <h2 class="ocard-table">
                            Meja {{ $order->table->number ?? '-' }}
                            @if ($order->customer_name)
                                <span class="block font-body text-base font-bold tracking-normal text-ink-2">{{ $order->customer_name }}</span>
                            @endif
                        </h2>
                        <span @class(['wait', 'is-warn' => $mins >= 10 && $mins < 20, 'is-late' => $mins >= 20])>{{ $mins }} mnt</span>
                    </header>

                    <p class="text-sm text-muted">
                        {{ $order->order_number }}, {{ $order->order_status === OrderStatus::Ready ? 'siap diantar' : 'masih dibuat di bar' }}
                    </p>

                    <ul class="ocard-items">
                        @foreach ($order->items as $item)
                            <li>
                                <p class="line-name"><span class="tabular-nums">{{ $item->quantity }}</span> x {{ $item->product_name }}</p>
                                @if ($item->modifiers->isNotEmpty())
                                    <p class="line-mods">{{ $item->modifiers->pluck('option_name')->join(', ') }}</p>
                                @endif
                                @if ($item->notes)
                                    <p class="note">Catatan: {{ $item->notes }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    @if ($order->notes)
                        <p class="note">Catatan pesanan: {{ $order->notes }}</p>
                    @endif

                    <div class="ocard-foot">
                        <button type="button" wire:click="markDelivered({{ $order->id }})" wire:loading.attr="disabled" class="btn btn-primary btn-block">Sudah diantar</button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    @if ($recent->isNotEmpty())
        <section class="mt-8" aria-labelledby="recent-delivered">
            <h2 id="recent-delivered" class="sub mt-0">Baru diantar</h2>
            <p class="mb-2 text-sm text-muted">Salah tekan? Kembalikan ke daftar dalam 30 menit.</p>
            <ul class="panel manage-list px-4">
                @foreach ($recent as $order)
                    <li wire:key="recent-{{ $order->id }}" class="manage-row last:border-b-0">
                        <span><span class="font-bold">Meja {{ $order->table->number ?? '-' }}</span><span class="text-muted">{{ $order->customer_name ? ', '.$order->customer_name : '' }}, {{ $order->updated_at->format('H:i') }}</span></span>
                        <button type="button" wire:click="undoDelivered({{ $order->id }})" class="btn btn-ghost btn-sm">Belum diantar</button>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
