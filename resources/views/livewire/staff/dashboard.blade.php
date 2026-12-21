<div wire:poll.15s class="dash">
    <x-staff.gateway-warning />

    {{-- Pembuka: sapaan, foto kopi, dan alur pesanan hari ini --}}
    <section class="dash-hero" aria-labelledby="dash-hello">
        <div class="dash-hello">
            <h1 id="dash-hello" class="dash-title">Halo, {{ $user->name }}.</h1>
            <p class="mt-3 text-muted">Pantau pesanan dan antrean bar hari ini.</p>
            <p class="mt-4"><span class="pill">Siap memulai hari ini?</span></p>
        </div>

        <div class="dash-photo" aria-hidden="true">
            <img src="{{ asset('img/dashboard.webp') }}" alt="" width="720" height="900">
        </div>

        <div class="dash-flow panel">
            <h2 class="text-sm text-muted">Alur pesanan hari ini</h2>
            <dl class="mt-2 grid">
                @foreach ($flow as $row)
                    <div class="dash-flow-row">
                        <dt>{{ $row['label'] }}</dt>
                        <dd class="tabular-nums">{{ $row['count'] }}</dd>
                    </div>
                @endforeach
            </dl>
            @isset($revenue)
                <p class="dash-revenue">
                    <span class="text-sm text-muted">Omzet hari ini</span>
                    <span class="font-bold tabular-nums">Rp {{ number_format($revenue, 0, ',', '.') }}</span>
                </p>
            @endisset
        </div>
    </section>

    <section class="dash-section" aria-labelledby="dash-queue">
        <h2 id="dash-queue" class="dash-head">Antrean terbaru</h2>

        <div class="panel overflow-x-auto">
            @if ($recent->isEmpty())
                <p class="p-6 text-muted">Belum ada pesanan hari ini. Pesanan dari meja muncul di sini otomatis.</p>
            @else
                <table class="dash-table">
                    <thead>
                        <tr>
                            <th scope="col">Order</th>
                            <th scope="col">Meja</th>
                            <th scope="col">Nama</th>
                            <th scope="col">Item</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recent as $order)
                            <tr wire:key="dash-order-{{ $order->id }}">
                                <td class="tabular-nums">
                                    {{ $order->order_number }}
                                    <span class="block text-xs text-muted">{{ $order->created_at->format('H:i') }}</span>
                                </td>
                                <td>{{ $order->table->number ?? '-' }}</td>
                                <td>{{ $order->customer_name ?? '-' }}</td>
                                <td class="dash-items">
                                    {{ $order->items->map(fn ($item) => $item->quantity.'× '.$item->product_name)->join(', ') }}
                                </td>
                                <td>
                                    <span @class(['pill', 'pill-accent' => $order->order_status === \App\Enums\OrderStatus::Ready])>
                                        {{ $statusLabels[$order->order_status->value] }}
                                    </span>
                                </td>
                                <td class="text-right font-bold tabular-nums whitespace-nowrap">{{ $order->formatted_total }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </section>

    @if ($shortcuts)
        <section class="dash-section" aria-labelledby="dash-shortcuts">
            <h2 id="dash-shortcuts" class="dash-head">Pintasan</h2>

            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($shortcuts as [$route, $title, $desc])
                    <li>
                        <a href="{{ route($route) }}" wire:navigate class="dash-card panel">
                            <span class="dash-card-title">{{ $title }}</span>
                            <span class="text-sm text-muted">{{ $desc }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
