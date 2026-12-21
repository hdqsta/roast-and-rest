@php $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp

<div class="flex flex-1 flex-col {{ $cartItems ? 'pb-28' : '' }}">
    <x-customer.bar title="Keranjang" :back="route('customer.menu')">
        @if (session('table_number'))
            <span class="table-tag">Meja {{ $tableNumber }}</span>
        @endif
    </x-customer.bar>

    @if (! empty($cartItems))
        <div class="p-4">
            <ul class="grid gap-3">
                @foreach ($cartItems as $itemId => $item)
                    <li wire:key="cart-item-{{ $itemId }}" class="line">
                        <div class="flex items-start gap-3">
                            @if (! empty($item['product_image']))
                                <div class="line-photo">
                                    <img src="{{ Storage::url($item['product_image']) }}" alt="" width="72" height="72" loading="lazy" decoding="async">
                                </div>
                            @endif
                            <div class="min-w-0">
                            <p class="line-name">{{ $item['product_name'] }}</p>
                            @if (! empty($item['modifiers']))
                                <p class="line-mods">{{ implode(', ', array_column($item['modifiers'], 'option_name')) }}</p>
                            @endif
                            @if (! empty($item['notes']))
                                <p class="line-mods">Catatan: {{ $item['notes'] }}</p>
                            @endif
                            <p class="mt-1 font-medium tabular-nums">{{ $rp($item['line_total']) }}</p>
                            </div>
                        </div>
                        <div class="flex items-center justify-between">
                            <div class="qty" role="group" aria-label="Jumlah {{ $item['product_name'] }}">
                                <button type="button" class="qty-btn" aria-label="Kurangi" wire:click="decrement('{{ $itemId }}')">
                                    <x-customer.icon name="minus" />
                                </button>
                                <span class="qty-val" aria-live="polite">{{ $item['quantity'] }}</span>
                                <button type="button" class="qty-btn" aria-label="Tambah" wire:click="increment('{{ $itemId }}')">
                                    <x-customer.icon name="plus" />
                                </button>
                            </div>
                            <button type="button" class="icon-btn" aria-label="Hapus {{ $item['product_name'] }}" wire:click="removeItem('{{ $itemId }}')">
                                <x-customer.icon name="trash" />
                            </button>
                        </div>
                    </li>
                @endforeach
            </ul>

            <dl class="sum">
                <div><dt>Subtotal</dt><dd>{{ $rp($totals['subtotal']) }}</dd></div>
                <div><dt>Pajak {{ config('payment.tax_rate') + 0 }}%</dt><dd>{{ $rp($totals['tax_amount']) }}</dd></div>
                <div class="sum-total"><dt>Total Pembayaran</dt><dd>{{ $rp($totals['total_amount']) }}</dd></div>
            </dl>
        </div>

        <div class="dock">
            <a href="{{ route('customer.checkout') }}" wire:navigate class="btn btn-primary btn-block justify-between">
                <span>Lanjut ke pembayaran</span>
                <span class="tabular-nums">{{ $rp($totals['total_amount']) }}</span>
            </a>
        </div>
    @else
        <div class="flex flex-1 flex-col items-start justify-center gap-3 px-6 py-10 text-ink-2">
            <p class="empty-title">Keranjang masih kosong.</p>
            <p>Pilih menu dulu, lalu kembali ke sini untuk membayar.</p>
            <a href="{{ route('customer.menu') }}" wire:navigate class="btn btn-secondary">Lihat menu</a>
        </div>
    @endif
</div>
