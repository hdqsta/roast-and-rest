<div
    x-data="{
        // Per device (localStorage), not per account: only one device prints.
        deviceId: null,
        wantsPrint: false,
        holder: null,
        notice: '',
        timer: null,
        init() {
            this.deviceId = this.store('rr-device-id') || this.newId();
            this.store('rr-device-id', this.deviceId);
            this.wantsPrint = this.store('rr-autoprint') === '1';
            this.sync();
            this.timer = setInterval(() => this.sync(), 4000);
        },
        destroy() { clearInterval(this.timer); },
        store(key, value) {
            try {
                if (value === undefined) return localStorage.getItem(key);
                localStorage.setItem(key, value);
            } catch (e) { return null; }
        },
        newId() {
            return (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 12));
        },
        label() {
            const ua = navigator.userAgent;
            const kind = /iPad|Tablet/i.test(ua) ? 'Tablet' : /Android/i.test(ua) ? 'Android' : /iPhone/i.test(ua) ? 'iPhone' : /Windows/i.test(ua) ? 'Windows' : /Mac/i.test(ua) ? 'Mac' : 'Perangkat';
            return kind + ' · ' + this.deviceId.slice(0, 4);
        },
        get isPrinter() { return this.holder && this.holder.id === this.deviceId; },
        async sync() {
            this.apply(await this.$wire.pollBarQueue(this.deviceId, this.wantsPrint ? this.label() : null));
        },
        apply(state) {
            this.holder = state.holder;
            if (this.wantsPrint && this.holder && ! this.isPrinter) {
                // Another device switched it on after us: we stop printing.
                this.wantsPrint = false;
                this.store('rr-autoprint', '0');
                this.notice = 'Cetak otomatis dipindah ke ' + this.holder.label + ' pukul ' + this.holder.since + '.';
            }
            if (this.isPrinter) this.enqueueReceipts(state.receipts);
        },
        async toggle() {
            if (this.isPrinter) {
                await this.$wire.releaseAutoPrint(this.deviceId);
                this.wantsPrint = false;
                this.store('rr-autoprint', '0');
                this.holder = null;
                return;
            }
            if (this.holder && ! await appConfirm('Cetak otomatis sedang aktif di ' + this.holder.label + '. Pindahkan ke perangkat ini?')) return;
            this.notice = '';
            this.wantsPrint = true;
            this.store('rr-autoprint', '1');
            this.apply(await this.$wire.claimAutoPrint(this.deviceId, this.label()));
        },
        enqueueReceipts(receipts) {
            if (! Array.isArray(receipts) || receipts.length === 0) return;

            const printed = JSON.parse(this.store('bar-printed-receipts') ?? '[]');

            receipts.forEach((receipt) => {
                if (printed.includes(receipt.id)) return;

                printed.push(receipt.id);

                // Hidden iframe: the receipt view prints itself on load, so the
                // ticket comes out at the bar without anyone touching the screen.
                const frame = document.createElement('iframe');
                frame.setAttribute('aria-hidden', 'true');
                frame.style.cssText = 'position:fixed;left:-10000px;top:0;width:1px;height:1px;border:0;';
                frame.src = receipt.url;
                document.body.appendChild(frame);
                setTimeout(() => frame.remove(), 30000);
            });

            this.store('bar-printed-receipts', JSON.stringify(printed.slice(-200)));
        },
    }">
    @php
        $columns = [
            'confirmed' => ['Baru', 'Belum ada pesanan baru. Pesanan yang sudah dibayar pelanggan muncul di sini.', 'startPreparing', 'Mulai buat'],
            'preparing' => ['Diproses', 'Tidak ada pesanan yang sedang dibuat.', 'markReady', 'Tandai siap diantar'],
            'ready' => ['Siap diantar', 'Belum ada pesanan yang siap diantar.', 'markCompleted', 'Sudah diantar'],
        ];
        $warnAt = (int) config('bar.wait_warning_minutes');
        $lateAt = (int) config('bar.wait_late_minutes');
    @endphp

    <div class="page-head">
        <h1 class="page-title">{{ config('payment.manual.merchant_name') }} bar</h1>

        <div wire:ignore class="grid justify-items-start gap-1 sm:justify-items-end">
            <button type="button" role="switch" class="switch" x-on:click="toggle()" x-bind:aria-checked="isPrinter ? 'true' : 'false'" aria-checked="false">
                <span class="switch-track" aria-hidden="true"><span class="switch-knob"></span></span>
                <span class="text-sm font-medium">Cetak struk otomatis di perangkat ini</span>
            </button>
            <p class="text-sm text-muted" aria-live="polite"
                x-text="isPrinter ? 'Struk baru dicetak dari perangkat ini.' : (holder ? 'Aktif di ' + holder.label + ' sejak ' + holder.since + '.' : 'Belum ada perangkat yang mencetak otomatis.')"></p>
            <p class="text-sm font-bold text-focus" role="status" x-show="notice" x-text="notice" x-cloak></p>
        </div>
    </div>

    <x-staff.flash />

    <div class="board">
        @foreach ($columns as $status => [$label, $empty, $action, $actionLabel])
            @php $list = $orders->get($status, collect()); @endphp
            <section class="col" aria-labelledby="col-{{ $status }}">
                <h2 id="col-{{ $status }}" class="col-title">
                    {{ $label }} <span class="col-count">{{ $list->count() }}</span>
                </h2>

                @forelse ($list as $order)
                    @php
                        $mins = $order->waitMinutes();
                        $since = $order->waitStartedAt();
                    @endphp
                    <article wire:key="bar-{{ $order->id }}-{{ $status }}" class="ocard [animation:rise_220ms_var(--ease-out)]" aria-label="Pesanan {{ $order->order_number }}, meja {{ $order->table->number ?? '-' }}">
                        <header class="ocard-head">
                            <h3 class="ocard-table">Meja {{ $order->table->number ?? '-' }}@if ($order->customer_name)<span class="block font-body text-base font-bold tracking-normal text-ink-2">{{ $order->customer_name }}</span>@endif</h3>
                            {{-- Dihitung di browser dari waktu bayar; wire:ignore supaya polling tidak mereset angkanya. --}}
                            <span wire:ignore
                                class="wait {{ $mins >= $lateAt ? 'is-late' : ($mins >= $warnAt ? 'is-warn' : '') }}"
                                x-data="{
                                    start: {{ $since->getTimestampMs() }},
                                    skew: {{ now()->getTimestampMs() }} - Date.now(),
                                    mins: {{ $mins }},
                                    timer: null,
                                    init() { this.timer = setInterval(() => { this.mins = Math.max(0, Math.floor((Date.now() + this.skew - this.start) / 60000)) }, 30000) },
                                    destroy() { clearInterval(this.timer) },
                                }"
                                x-bind:class="{ 'is-warn': mins >= {{ $warnAt }} && mins < {{ $lateAt }}, 'is-late': mins >= {{ $lateAt }} }"
                                title="Menunggu sejak dibayar">
                                <span x-text="mins + ' mnt'">{{ $mins }} mnt</span>
                            </span>
                        </header>
                        <p class="-mt-2 text-sm text-muted tabular-nums">{{ $order->order_number }}, {{ $since->format('H:i') }}</p>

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
                            <div class="ocard-actions">
                                <a href="{{ route('staff.orders.receipt', $order) }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">
                                    {{ $order->receipt_printed_at ? 'Cetak ulang struk' : 'Cetak struk' }}
                                </a>
                                <button type="button" wire:click="{{ $action }}({{ $order->id }})" class="btn btn-primary btn-sm">
                                    {{ $actionLabel }}
                                </button>
                            </div>
                        </div>
                    </article>
                @empty
                    <p class="empty-col">{{ $empty }}</p>
                @endforelse
            </section>
        @endforeach
    </div>
</div>
