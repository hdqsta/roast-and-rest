@php $rp = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.'); @endphp

<div class="flex flex-1 flex-col pb-28">
    <x-customer.bar title="Konfirmasi" :back="route('customer.cart')">
        <span class="table-tag">Meja {{ $tableNumber }}</span>
    </x-customer.bar>

    <div class="p-4">
        @error('order')
            <p role="alert" class="mb-4 rounded-card border border-error p-4 text-sm font-medium text-error">{{ $message }}</p>
        @enderror

        <h2 class="sub mt-0">Ringkasan</h2>
        <ul>
            @foreach ($cartItems as $item)
                <li class="sumline">
                    <div class="min-w-0">
                        <p class="line-name">{{ $item['quantity'] }} x {{ $item['product_name'] }}</p>
                        @if (! empty($item['modifiers']))
                            <p class="line-mods">{{ implode(', ', array_column($item['modifiers'], 'option_name')) }}</p>
                        @endif
                        @if (! empty($item['notes']))
                            <p class="line-mods">Catatan: {{ $item['notes'] }}</p>
                        @endif
                    </div>
                    <span class="shrink-0 whitespace-nowrap tabular-nums">{{ $rp($item['line_total']) }}</span>
                </li>
            @endforeach
        </ul>

        <dl class="sum">
            <div><dt>Subtotal</dt><dd>{{ $rp($totals['subtotal']) }}</dd></div>
            <div><dt>Pajak {{ config('payment.tax_rate') + 0 }}%</dt><dd>{{ $rp($totals['tax_amount']) }}</dd></div>
            <div class="sum-total"><dt>Total Tagihan</dt><dd>{{ $rp($totals['total_amount']) }}</dd></div>
        </dl>

        <div class="mt-6 grid gap-1">
            <label class="field-label" for="customer-name">Nama pemesan</label>
            <input id="customer-name" type="text" class="input" maxlength="60" autocomplete="given-name" placeholder="Contoh: Rani" wire:model="customerName" required>
            <x-input-error :messages="$errors->get('customerName')" />
        </div>

        <div class="mt-4 grid gap-1">
            <label class="field-label" for="order-note">Catatan pesanan (opsional)</label>
            <textarea id="order-note" class="input" rows="2" maxlength="500" placeholder="Contoh: makanan diantar bersamaan" wire:model="orderNotes"></textarea>
        </div>

        <p class="mt-6 text-sm text-muted">Pembayaran dengan QRIS. Kode QRIS muncul setelah kamu menekan tombol di bawah.</p>
    </div>

    <div class="dock">
        <button type="button" class="btn btn-primary btn-block justify-between" wire:click="placeOrder" wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="placeOrder">Bayar dengan QRIS</span>
            <span wire:loading wire:target="placeOrder">Memproses pesanan...</span>
            <span class="tabular-nums">{{ $rp($totals['total_amount']) }}</span>
        </button>
    </div>
</div>
