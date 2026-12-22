@use('App\Enums\OrderStatus', 'Status')
@use('App\Enums\PaymentStatus')
@php
    $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.');
    $payment = $order->latestPayment;
    $isManualQris = $payment?->gateway === 'manual';
    $isPending = $order->order_status === Status::PendingPayment && ! $order->hasAmountMismatch();
    $isClaimed = $isPending && $order->payment_claimed_at !== null;
    $isExpired = $order->isExpired() && ! $isClaimed;
    $isPaid = $order->payment_status === PaymentStatus::Paid && $order->order_status !== Status::Cancelled;

    $steps = [
        [Status::Confirmed, 'Pembayaran diterima. Pesanan menunggu dibuat.'],
        [Status::Preparing, 'Pesananmu sedang disiapkan.'],
        [Status::Ready, 'Pelayan mengantar pesanan ke mejamu.'],
    ];
    $at = match ($order->order_status) {
        Status::Preparing => 1,
        Status::Ready => 2,
        Status::Completed => 3,
        default => 0,
    };
@endphp

<div class="flex flex-1 flex-col pb-28" x-data x-init="guestOrders.add([@js($order->public_token)])">
    {{-- Keyed by interval so a changed interval (or none) replaces the poller element. --}}
    @if ($pollSeconds)
        <span wire:key="poll-{{ $pollSeconds }}" wire:poll.{{ $pollSeconds }}s hidden></span>
    @endif
    <x-customer.bar :title="$isPending ? 'Pembayaran' : 'Status pesanan'">
        <span class="table-tag">Meja {{ $order->table->number ?? '-' }}{{ $order->customer_name ? ', '.$order->customer_name : '' }}</span>
    </x-customer.bar>

    <div class="p-4">
        @if (session()->has('success'))
            <p role="status" class="mb-4 rounded-card border border-success p-3 text-sm font-medium text-success">{{ session('success') }}</p>
        @endif

        @if ($order->needs_review)
            <div role="alert" class="mb-4 grid gap-1 rounded-card border border-focus p-4">
                <p class="font-bold">Perlu verifikasi kasir</p>
                <p class="text-sm text-ink-2">Pembayaranmu masuk setelah batas waktu atau perlu dicek manual. Kasir sedang memverifikasi. Hubungi kasir kalau butuh bantuan.</p>
            </div>
        @endif

        @if ($order->order_status === Status::Cancelled && ! $order->needs_review)
            <div role="alert" class="grid justify-items-center gap-3 rounded-card border border-focus p-6 text-center">
                <p class="empty-title">Pesanan dibatalkan.</p>
                <p class="text-ink-2">Waktu pembayaran habis atau pesanan dibatalkan kasir.</p>
                <a href="{{ route('customer.menu') }}" wire:navigate class="btn btn-secondary">Kembali ke menu</a>
            </div>
        @endif

        {{-- Pembayaran --}}
        @if ($isPending)
            <div class="flex flex-col items-center gap-2 text-center">
                <span class="table-tag bg-paper-2">{{ $isClaimed ? 'Menunggu konfirmasi kasir' : 'Menunggu Pembayaran' }}</span>
                @unless ($isManualQris)
                    <p class="mt-2 text-muted">Total pembayaran</p>
                    <p class="font-display text-[3rem] leading-none tabular-nums">{{ $rp($order->total_amount) }}</p>
                @endunless

                @if ($isClaimed)
                    <div role="status" class="mt-3 grid w-full justify-items-center gap-2 rounded-card border-2 border-accent bg-surface p-5">
                        <x-customer.icon name="check" :size="32" class="text-accent" />
                        <p class="font-display text-[1.728rem] leading-tight">Terima kasih, pembayaran sedang dicek</p>
                        <p class="text-ink-2">Kamu menandai sudah bayar pukul {{ $order->payment_claimed_at->format('H:i') }}. Kasir mencocokkan <span class="font-bold tabular-nums">{{ $rp($order->total_amount) }}</span> dengan mutasi QRIS, lalu pesananmu langsung dibuat.</p>
                        <p class="text-sm text-muted">Halaman ini berubah otomatis. Tidak perlu bayar lagi.</p>
                    </div>
                    <p class="text-sm text-muted">No. pesanan {{ $order->order_number }}</p>
                @elseif ($isExpired)
                    <div role="alert" class="mt-6 grid justify-items-center gap-3 rounded-card border border-focus p-6">
                        <p class="empty-title">Waktu pembayaran habis.</p>
                        <p class="text-ink-2">Kalau kamu sudah membayar, tunjukkan bukti bayar ke kasir. Kalau belum, pesan ulang dari menu.</p>
                        <a href="{{ route('customer.menu') }}" wire:navigate class="btn btn-secondary">Kembali ke menu</a>
                    </div>
                @else
                    @if ($isManualQris)
                        <div class="mt-3 w-full rounded-card border-2 border-accent bg-surface p-4 text-center">
                            <p class="font-bold">Ketik nominal ini di aplikasi pembayaranmu</p>
                            <p class="mt-2 font-display text-[3rem] leading-none tabular-nums">{{ $rp($order->total_amount) }}</p>
                            <p class="mt-2 text-sm text-ink-2">QRIS statis tidak memuat nominal. Pastikan nominal sama persis, lalu tunggu kasir mengonfirmasi.</p>
                            <p class="mt-2 text-sm text-muted">Penerima: <span class="font-bold text-ink">{{ config('payment.manual.merchant_name') }}</span></p>
                        </div>
                    @endif

                    <div class="mt-3 rounded-card border border-rule bg-receipt p-3">
                        @if (! $isManualQris && $payment?->qr_string)
                            <div class="h-60 w-60 [&>svg]:h-full [&>svg]:w-full" role="img" aria-label="QRIS {{ $order->order_number }}">{!! \App\Support\QrCode::svg($payment->qr_string) !!}</div>
                        @elseif ($payment?->qr_url)
                            <img src="{{ asset($payment->qr_url) }}" alt="QRIS {{ $isManualQris ? config('payment.manual.merchant_name') : $order->order_number }}" class="h-60 w-60 object-contain">
                        @else
                            <p class="grid h-60 w-60 place-items-center px-6 text-sm text-ink-2">
                                {{ $isManualQris ? 'QRIS statis merchant belum dikonfigurasi. Silakan bayar langsung di kasir.' : 'QRIS tidak tersedia. Silakan bayar di kasir.' }}
                            </p>
                        @endif
                    </div>
                    <p class="text-sm text-muted">Bisa dibayar dengan m-banking atau e-wallet yang mendukung QRIS.</p>

                    @if ($order->expires_at)
                        <p class="mt-2 text-[1.2rem]"
                            x-data="{
                                end: {{ $order->expires_at->getTimestampMs() }},
                                left: '--:--',
                                init() { this.tick(); this.timer = setInterval(() => this.tick(), 1000); },
                                destroy() { clearInterval(this.timer); },
                                tick() {
                                    const ms = Math.max(0, this.end - Date.now());
                                    this.left = String(Math.floor(ms / 60000)).padStart(2, '0') + ':' + String(Math.floor(ms % 60000 / 1000)).padStart(2, '0');
                                },
                            }">
                            Selesaikan dalam <strong class="font-display text-[1.728rem] font-normal tabular-nums text-focus" x-text="left">--:--</strong>
                        </p>
                    @endif
                    <p class="text-sm text-muted">No. pesanan {{ $order->order_number }}</p>
                @endif
            </div>
        @endif

        {{-- Status setelah dibayar --}}
        @if ($isPaid)
            <div class="grid justify-items-start gap-1 pb-4">
                <p class="text-muted">Nomor pesanan</p>
                <p class="break-all font-display text-[2.2rem] leading-none">{{ $order->order_number }}</p>
            </div>

            <ol class="mt-2 grid" aria-label="Tahap pesanan">
                @foreach ($steps as $i => [$status, $hint])
                    <li class="step {{ $i < $at ? 'done' : '' }} {{ $i === $at ? 'now' : '' }}" @if ($i === $at) aria-current="step" @endif>
                        <span class="step-mark" aria-hidden="true">
                            @if ($i < $at)
                                <x-customer.icon name="check" :size="16" />
                            @else
                                {{ $i + 1 }}
                            @endif
                        </span>
                        <span class="grid gap-0.5 pt-1">
                            <span class="step-label">{{ $status->label() }}</span>
                            @if ($i === $at)
                                <span class="step-hint" aria-live="polite">{{ $hint }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>

            @if ($order->order_status === Status::Completed)
                <p class="mt-6 font-display text-[1.44rem]">Selesai. Selamat menikmati!</p>
            @endif
        @endif

        <h2 class="sub">Ringkasan</h2>
        <ul>
            @foreach ($order->items as $item)
                <li class="sumline">
                    <div class="min-w-0">
                        <p class="line-name">{{ $item->quantity }} x {{ $item->product_name }}</p>
                        @if ($item->modifiers->isNotEmpty())
                            <p class="line-mods">{{ $item->modifiers->pluck('option_name')->implode(', ') }}</p>
                        @endif
                        @if ($item->notes)
                            <p class="line-mods">Catatan: {{ $item->notes }}</p>
                        @endif
                    </div>
                    <span class="shrink-0 whitespace-nowrap tabular-nums">{{ $rp($item->line_total) }}</span>
                </li>
            @endforeach
        </ul>

        @if ($order->notes)
            <p class="mt-3 text-sm text-ink-2"><span class="font-bold">Catatan pesanan:</span> {{ $order->notes }}</p>
        @endif

        <dl class="sum">
            <div><dt>Subtotal</dt><dd>{{ $rp($order->subtotal) }}</dd></div>
            <div><dt>Pajak</dt><dd>{{ $rp($order->tax_amount) }}</dd></div>
            <div class="sum-total"><dt>{{ $isPaid ? 'Total dibayar' : 'Total pembayaran' }}</dt><dd>{{ $rp($order->total_amount) }}</dd></div>
        </dl>
    </div>

    <div class="dock grid gap-2">
        @if ($isPending && ! $isExpired)
            @if ($isManualQris && $payment?->qr_url && ! $isClaimed)
                <button type="button" class="btn btn-primary btn-block" wire:click="claimPaid" wire:confirm="Sudah transfer {{ $rp($order->total_amount) }} lewat QRIS? Kasir akan mencocokkan pembayaranmu.">
                    Saya sudah bayar
                </button>
            @endif
            <button type="button" class="btn btn-secondary btn-block" wire:click="checkPaymentStatus">
                <span wire:loading.remove wire:target="checkPaymentStatus">Cek status pembayaran</span>
                <span wire:loading wire:target="checkPaymentStatus">Mengecek...</span>
            </button>
            @if (app()->environment(['local', 'testing']))
                <button type="button" class="btn btn-ghost btn-sm btn-block" wire:click="simulatePayment">Simulasikan pembayaran berhasil (khusus lokal)</button>
            @endif
        @else
            <a href="{{ route('customer.menu') }}" wire:navigate class="btn btn-primary btn-block">Tambah pesanan</a>
        @endif
        <a href="{{ route('customer.orders') }}" wire:navigate class="btn btn-ghost btn-sm btn-block">Semua pesanan saya</a>
    </div>
</div>
