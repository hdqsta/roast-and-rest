<div wire:poll.5s="pollOrders">
    @php
        $tabs = [
            'active' => ['Semua aktif', null],
            'pending' => ['Menunggu bayar', $stats['pending_count']],
            'needs_review' => ['Perlu review', $stats['review_count']],
            'paid' => ['Di bar', null],
            'history' => ['Riwayat', null],
        ];
        $rp = fn (int $amount): string => 'Rp '.number_format($amount, 0, ',', '.');
    @endphp

    <div class="page-head">
        <h1 class="page-title">{{ config('payment.manual.merchant_name') }} kasir</h1>

        <label class="w-full sm:w-72">
            <span class="sr-only">Cari pesanan</span>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari no pesanan, meja, atau nama" class="input py-2">
        </label>
    </div>

    <x-staff.gateway-warning />
    <x-staff.flash />

    <dl class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="panel p-4">
            <dt class="text-sm text-muted">Omzet hari ini</dt>
            <dd class="mt-1 text-[1.2rem] font-bold tabular-nums">{{ $rp((int) $stats['revenue_today']) }}</dd>
        </div>
        <div class="panel p-4 {{ $stats['pending_count'] > 0 ? 'border-2 border-accent' : '' }}">
            <dt class="text-sm text-muted">Menunggu bayar</dt>
            <dd class="mt-1 text-[1.2rem] font-bold tabular-nums">{{ $stats['pending_count'] }}</dd>
        </div>
        <div class="panel p-4 {{ $stats['review_count'] > 0 ? 'border-2 border-error' : '' }}">
            <dt class="text-sm {{ $stats['review_count'] > 0 ? 'font-bold text-error' : 'text-muted' }}">Perlu review</dt>
            <dd class="mt-1 text-[1.2rem] font-bold tabular-nums">{{ $stats['review_count'] }}</dd>
        </div>
        <div class="panel p-4">
            <dt class="text-sm text-muted">Lunas hari ini</dt>
            <dd class="mt-1 text-[1.2rem] font-bold tabular-nums">{{ $stats['paid_today_count'] }}</dd>
        </div>
    </dl>

    <div class="-mx-4 mb-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] md:mx-0 md:px-0" role="group" aria-label="Saring pesanan">
        @foreach ($tabs as $key => [$label, $count])
            <button type="button" wire:click="setTab('{{ $key }}')" class="chip" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}">
                {{ $label }}
                @if ($count)
                    <span class="tabular-nums">{{ $count }}</span>
                @endif
            </button>
        @endforeach
    </div>

    <div class="grid items-start gap-3 md:grid-cols-2 xl:grid-cols-3">
        @forelse ($orders as $order)
            @php
                $mismatch = $order->hasAmountMismatch();
                $awaitingPayment = ! $mismatch && $order->payment_status === \App\Enums\PaymentStatus::Pending && $order->order_status !== \App\Enums\OrderStatus::Cancelled;
                $paidLate = $order->needs_review && $order->order_status === \App\Enums\OrderStatus::Cancelled;
                $claimed = $order->isPaymentClaimed();
                $claimOverdue = $order->isPaymentClaimOverdue();
            @endphp
            <article wire:key="cashier-{{ $order->id }}" aria-label="Pesanan {{ $order->order_number }}, meja {{ $order->table->number ?? '-' }}"
                class="ocard {{ $claimOverdue || $order->needs_review ? 'border-2 border-error' : ($awaitingPayment ? 'border-2 border-accent' : '') }} {{ $claimed ? 'shadow-[0_0_0_4px_var(--color-paper-3)]' : '' }}">

                @if ($claimed)
                    <div class="grid gap-1">
                        <p class="pill pill-accent justify-self-start">Pelanggan bilang sudah bayar, {{ $order->payment_claimed_at->format('H:i') }}</p>
                        @if ($claimOverdue)
                            <p class="text-sm font-bold text-error" role="alert">Sudah {{ (int) floor($order->payment_claimed_at->diffInMinutes(now())) }} menit, cek mutasi atau batalkan.</p>
                        @endif
                    </div>
                @elseif ($mismatch)
                    <p class="pill pill-error justify-self-start">Perlu review: nominal tidak cocok</p>
                @elseif ($order->needs_review)
                    <p class="pill pill-error justify-self-start">Perlu review: {{ $paidLate ? 'dibayar setelah kedaluwarsa' : 'cek mutasi pembayaran' }}</p>
                @elseif ($awaitingPayment)
                    <p class="pill pill-accent justify-self-start">Menunggu konfirmasi bayar</p>
                @endif

                <header class="ocard-head">
                    <h3 class="ocard-table">Meja {{ $order->table->number ?? '-' }}@if ($order->customer_name)<span class="block font-body text-base font-bold tracking-normal text-ink-2">{{ $order->customer_name }}</span>@endif</h3>
                    <span class="text-sm text-muted tabular-nums">{{ $order->order_number }}, {{ $order->created_at->format('H:i') }}</span>
                </header>

                @unless ($awaitingPayment || $order->needs_review)
                    <div class="flex flex-wrap gap-2">
                        <span class="pill">{{ $order->payment_status->label() }}</span>
                        <span class="pill">{{ $order->order_status->label() }}</span>
                    </div>
                @endunless

                <ul class="ocard-items">
                    @foreach ($order->items as $item)
                        <li class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="line-name"><span class="tabular-nums">{{ $item->quantity }}</span> x {{ $item->product_name }}</p>
                                @if ($item->modifiers->isNotEmpty())
                                    <p class="line-mods">{{ $item->modifiers->pluck('option_name')->join(', ') }}</p>
                                @endif
                                @if ($item->notes)
                                    <p class="note">Catatan: {{ $item->notes }}</p>
                                @endif
                            </div>
                            <span class="whitespace-nowrap tabular-nums">{{ $rp($item->line_total) }}</span>
                        </li>
                    @endforeach
                </ul>

                @if ($order->notes)
                    <p class="note">Catatan pesanan: {{ $order->notes }}</p>
                @endif

                <div class="ocard-foot">
                    <dl class="grid gap-1 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-muted">Subtotal</dt><dd class="tabular-nums">{{ $rp($order->subtotal) }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-muted">Pajak</dt><dd class="tabular-nums">{{ $rp($order->tax_amount) }}</dd></div>
                        <div class="flex items-baseline justify-between gap-4 pt-2 border-t border-rule">
                            <dt class="font-bold text-base">Total</dt>
                            <dd class="tabular-nums {{ $awaitingPayment ? 'font-display text-[2.074rem] leading-none' : 'font-bold text-[1.2rem]' }}">{{ $order->formatted_total }}</dd>
                        </div>
                    </dl>

                    @if ($awaitingPayment)
                        <p class="text-sm text-ink-2">Cocokkan nominal ini dengan mutasi QRIS sebelum konfirmasi.</p>
                        <button type="button" wire:click="confirmPayment({{ $order->id }})" wire:confirm="Konfirmasi pembayaran {{ $order->formatted_total }} untuk pesanan {{ $order->order_number }} sudah masuk?" class="btn btn-primary btn-block">
                            Konfirmasi lunas
                        </button>
                    @endif

                    @if ($mismatch)
                        <p class="text-sm font-bold text-error">Uang masuk {{ $rp((int) $order->latestPayment?->received_amount) }}, seharusnya {{ $order->formatted_total }}. Cek mutasi dan selesaikan selisihnya dengan pelanggan.</p>
                        <button type="button" wire:click="resolveReview({{ $order->id }})" wire:confirm="Selisih pembayaran {{ $order->order_number }} sudah beres? Pesanan akan dicatat lunas {{ $order->formatted_total }} dan dikirim ke bar." class="btn btn-primary btn-block">
                            Selisih beres, kirim ke bar
                        </button>
                    @elseif ($paidLate)
                        <button type="button" wire:click="resolveReview({{ $order->id }})" class="btn btn-primary btn-block">
                            Setujui dan kirim ke bar
                        </button>
                    @elseif ($order->needs_review)
                        <p class="text-sm font-bold text-error">Ada pembayaran kedua atau refund sebagian untuk pesanan ini. Cek mutasi, lalu bereskan selisihnya dengan pelanggan. Pesanan tetap diproses.</p>
                        <button type="button" wire:click="resolveReview({{ $order->id }})" class="btn btn-primary btn-block">
                            Sudah dicek
                        </button>
                    @endif

                    <div class="ocard-actions">
                        <a href="{{ route('staff.orders.receipt', $order) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                            {{ $order->receipt_printed_at ? 'Cetak ulang struk' : 'Cetak struk' }}
                        </a>

                        @if ($order->order_status === \App\Enums\OrderStatus::Ready)
                            <button type="button" wire:click="markCompleted({{ $order->id }})" class="btn btn-secondary btn-sm">
                                Sudah diantar
                            </button>
                        @endif
                    </div>

                    @if ($mismatch || (! $order->isPaid() && $order->order_status !== \App\Enums\OrderStatus::Cancelled))
                        {{-- Dipisah dari tombol lain supaya tidak tertekan tidak sengaja. --}}
                        <div class="mt-2 flex justify-end border-t border-dashed border-rule pt-3">
                            <button type="button" wire:click="cancelOrder({{ $order->id }})" wire:confirm="Batalkan pesanan {{ $order->order_number }} (Meja {{ $order->table->number ?? '-' }})? Pesanan yang dibatalkan tidak bisa dikembalikan." class="btn btn-ghost btn-sm text-error">
                                Batalkan pesanan
                            </button>
                        </div>
                    @endif
                </div>
            </article>
        @empty
            <div class="panel col-span-full p-8 text-center">
                <p class="empty-title">Belum ada pesanan</p>
                <p class="mt-1 text-sm text-muted">Pesanan baru dari meja muncul di sini otomatis.</p>
            </div>
        @endforelse
    </div>

    {{ $orders->links('staff.pagination') }}
</div>
