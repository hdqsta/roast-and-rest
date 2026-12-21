@php
    // Foto minuman di-crop lebih rapat daripada makanan (mockup: data-kind).
    $drinkCategories = ['Coffee Series', 'Non-Coffee', 'On Cheese', 'Mocktail', 'Matcha'];
@endphp

{{--
    Menu per kategori: tab memilih kategori (0 = Semua), isi langsung berganti tanpa scroll panjang.
    Di HP bisa geser kiri/kanan untuk kategori berikut/sebelumnya. Tanpa JS semua kategori tetap tampil.
--}}
<div
    class="flex flex-1 flex-col {{ $cartCount > 0 ? 'pb-32' : '' }}"
    x-data="{
        active: 0,
        order: [0, {{ $categories->pluck('id')->join(', ') }}],
        touch: null,
        init() {
            let saved = null;
            try { saved = Number(sessionStorage.getItem('menu-category')); } catch (e) {}
            if (saved && this.order.includes(saved)) this.active = saved;
            this.$nextTick(() => this.revealTab(false));
        },
        shows(id) {
            return this.active === 0 || this.active === id;
        },
        select(id, dir = 0) {
            if (this.active === id) return;
            if (!dir) dir = this.order.indexOf(id) > this.order.indexOf(this.active) ? 1 : -1;
            this.active = id;
            try { sessionStorage.setItem('menu-category', id); } catch (e) {}
            if (window.scrollY > 0) window.scrollTo({ top: 0 });
            this.revealTab(true);
            if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
                this.$refs.list.animate(
                    [{ transform: `translateX(${dir * 32}px)`, opacity: 0 }, { transform: 'none', opacity: 1 }],
                    { duration: 220, easing: 'cubic-bezier(0.16, 1, 0.3, 1)' },
                );
            }
        },
        // Geser hanya berpindah antar kategori; mode Semua dibuka/ditinggalkan lewat tab saja.
        step(dir) {
            if (this.active === 0) return;
            const next = this.order[this.order.indexOf(this.active) + dir];
            if (next) this.select(next, dir);
        },
        revealTab(smooth) {
            const tab = this.$refs.tabs.querySelector(`[data-tab='${this.active}']`);
            if (tab) this.$refs.tabs.scrollTo({ left: tab.offsetLeft - 16, behavior: smooth ? 'smooth' : 'auto' });
        },
        // Geser dihitung hanya kalau jelas horizontal dan cukup jauh, supaya scroll ke bawah tidak ikut pindah kategori.
        swipeEnd(e) {
            if (!this.touch) return;
            const dx = e.changedTouches[0].clientX - this.touch.x;
            const dy = e.changedTouches[0].clientY - this.touch.y;
            this.touch = null;
            if (Math.abs(dx) > 60 && Math.abs(dx) > Math.abs(dy) * 1.5) this.step(dx < 0 ? 1 : -1);
        },
    }"
>
    <div class="sticky top-0 z-30" x-ref="head">
        <x-customer.bar :title="config('payment.manual.merchant_name')" class="static">
            @if (session('table_number'))
                <span class="table-tag">Meja {{ session('table_number') }}</span>
            @endif
        </x-customer.bar>

        <div class="tabs" role="tablist" aria-label="Kategori menu" x-ref="tabs">
            @if ($categories->isNotEmpty())
                <button type="button" role="tab" class="tab" data-tab="0" aria-controls="menu-list" aria-selected="true"
                    :aria-selected="active === 0 ? 'true' : 'false'" x-on:click="select(0)">
                    Semua
                </button>
            @endif
            @foreach ($categories as $category)
                <button
                    type="button"
                    role="tab"
                    class="tab"
                    wire:key="tab-{{ $category->id }}"
                    data-tab="{{ $category->id }}"
                    aria-controls="menu-list"
                    aria-selected="false"
                    :aria-selected="active === {{ $category->id }} ? 'true' : 'false'"
                    x-on:click="select({{ $category->id }})">
                    {{ $category->name }}
                </button>
            @endforeach
        </div>

        {{-- Pantau pesanan sebelumnya tanpa keluar dari menu. Status ikut diperbarui setiap halaman ini dirender ulang. --}}
        @if ($myOrderCount)
            <a href="{{ route('customer.orders') }}" wire:navigate class="order-strip">
                <span>{{ $myOrderCount }} pesanan hari ini</span>
                <span class="inline-flex items-center gap-1 font-medium">{{ $latestOrder->needs_review ? 'Perlu verifikasi kasir' : $latestOrder->order_status->label() }} <x-customer.icon name="chevron" :size="16" /></span>
            </a>
        @else
            <a href="{{ route('customer.orders') }}" wire:navigate class="order-strip" x-data x-show="guestOrders.today().length" x-cloak>
                <span>Pesanan saya</span>
                <span class="inline-flex items-center gap-1 font-medium">Lihat <x-customer.icon name="chevron" :size="16" /></span>
            </a>
        @endif
    </div>

    <div id="menu-list" class="px-4 pb-4" x-ref="list"
        x-on:touchstart.passive="touch = { x: $event.touches[0].clientX, y: $event.touches[0].clientY }"
        x-on:touchend.passive="swipeEnd($event)"
        x-on:touchcancel.passive="touch = null">
        @if ($categories->isNotEmpty())
            {{-- Cover hanya di tab Semua; bawahnya memudar ke warna kertas. --}}
            <figure class="menu-cover" x-show="active === 0">
                <img src="{{ asset('img/menu-cover.webp') }}" alt="Es kopi susu dan croissant di meja abu-abu dekat jendela" width="860" height="520" fetchpriority="high" decoding="async">
                <figcaption class="menu-cover-text">Pesan dari meja, kami antar</figcaption>
            </figure>
        @endif
        @forelse ($categories as $category)
            <section
                id="cat-{{ $category->id }}"
                data-cat="{{ $category->id }}"
                wire:key="cat-{{ $category->id }}"
                x-show="shows({{ $category->id }})"
                aria-labelledby="cat-title-{{ $category->id }}">
                <h2 id="cat-title-{{ $category->id }}" class="sub" :class="(active !== 0 || {{ $loop->first ? 'true' : 'false' }}) && 'mt-4'">{{ $category->name }}</h2>

                <ul class="grid gap-3">
                    @foreach ($category->products as $product)
                        @php
                            $out = ! $product->is_available;
                            $count = $inCart[$product->id] ?? 0;
                        @endphp
                        <li
                            wire:key="product-{{ $product->id }}"
                            data-kind="{{ in_array($category->name, $drinkCategories) ? 'drink' : 'food' }}"
                            class="product {{ $out ? 'is-out' : '' }} {{ $product->image ? '' : 'no-img' }}">
                            @if ($product->image)
                                <button type="button" class="product-photo" tabindex="-1" aria-hidden="true" @disabled($out) wire:click="openProductModal({{ $product->id }})">
                                    <img src="{{ Storage::url($product->image) }}" alt="" width="96" height="96" loading="lazy" decoding="async">
                                </button>
                            @endif

                            <button type="button" class="product-main" @disabled($out) wire:click="openProductModal({{ $product->id }})">
                                <span class="product-name">{{ $product->name }}</span>
                                @if ($product->description)
                                    <span class="product-desc">{{ $product->description }}</span>
                                @endif
                            </button>

                            <div class="product-act">
                                <span class="product-price">{{ $product->formatted_price }}</span>
                                @if ($out)
                                    <span class="badge-out">Habis</span>
                                @else
                                    <button type="button" class="btn btn-add" wire:click="quickAdd({{ $product->id }})" aria-label="Tambah {{ $product->name }}">
                                        <x-customer.icon name="plus" :size="18" />
                                        <span>{{ $count ? $count.' di keranjang' : 'Tambah' }}</span>
                                    </button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <div class="flex flex-col gap-3 py-16">
                <p class="empty-title">Menu belum tersedia</p>
                <p class="text-ink-2">Silakan tanya kasir untuk memesan</p>
            </div>
        @endforelse
    </div>

    {{-- Bottom sheet modifier --}}
    @if ($showModal && $selectedProduct)
        <div class="fixed inset-0 z-50 flex items-end justify-center" x-on:keydown.escape.window="$wire.closeModal()">
            <button type="button" class="absolute inset-0 bg-ink opacity-50 animate-[fade_220ms_var(--ease-out)]" aria-label="Tutup" wire:click="closeModal"></button>

            <div
                class="relative flex max-h-[90dvh] w-full max-w-[430px] flex-col rounded-t-[20px] bg-surface animate-[rise_220ms_var(--ease-out)]"
                role="dialog" aria-modal="true" aria-labelledby="sheet-title"
                x-init="$el.focus()" tabindex="-1">
                <div class="flex items-start gap-3 pb-2 pl-6 pr-2 pt-4">
                    @if ($selectedProduct->image)
                        <span class="block h-[88px] w-[88px] shrink-0 overflow-hidden rounded-ctl bg-photo">
                            <img src="{{ Storage::url($selectedProduct->image) }}" alt="" width="88" height="88" class="h-full w-full scale-[1.4] object-cover">
                        </span>
                    @endif
                    <div class="min-w-0 flex-1">
                        <h2 id="sheet-title" class="font-display text-[1.728rem] leading-[1.1] tracking-[-0.02em]">{{ $selectedProduct->name }}</h2>
                        @if ($selectedProduct->description)
                            <p class="product-desc mt-1">{{ $selectedProduct->description }}</p>
                        @endif
                    </div>
                    <button type="button" class="icon-btn" aria-label="Tutup" wire:click="closeModal">
                        <x-customer.icon name="close" />
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-6 pb-4">
                    @foreach ($selectedProduct->modifierGroups as $group)
                        @php $isSingle = $group->max_select === 1; @endphp
                        <fieldset wire:key="group-{{ $group->id }}" class="mt-4 grid gap-1">
                            <legend class="field-label">{{ $group->name }}</legend>
                            @error("modifiers.{$group->id}")
                                <p class="text-sm font-medium text-error">{{ $message }}</p>
                            @enderror
                            @foreach ($group->options as $option)
                                <label wire:key="opt-{{ $option->id }}" class="opt">
                                    @if ($isSingle)
                                        <input type="radio" name="group_{{ $group->id }}" value="{{ $option->id }}" wire:model.live="selectedModifiers.{{ $group->id }}">
                                    @else
                                        <input type="checkbox" value="{{ $option->id }}" wire:model.live="selectedModifiers.{{ $group->id }}">
                                    @endif
                                    <span class="opt-mark" aria-hidden="true"></span>
                                    <span class="flex-1">{{ $option->name }}</span>
                                    @if ($option->price_delta > 0)
                                        <span class="text-sm tabular-nums text-muted">+Rp {{ number_format($option->price_delta, 0, ',', '.') }}</span>
                                    @endif
                                </label>
                            @endforeach
                        </fieldset>
                    @endforeach

                    <div class="mt-4 grid gap-1">
                        <label class="field-label" for="item-note">Catatan</label>
                        <textarea id="item-note" class="input" rows="2" maxlength="200" placeholder="Contoh: tanpa sedotan" wire:model="notes"></textarea>
                    </div>

                    <div class="mt-4 flex items-center justify-between">
                        <span class="field-label mb-0">Jumlah</span>
                        <div class="qty" role="group" aria-label="Jumlah">
                            <button type="button" class="qty-btn" aria-label="Kurangi" wire:click="decrementQuantity" @disabled($quantity <= 1)>
                                <x-customer.icon name="minus" />
                            </button>
                            <span class="qty-val" aria-live="polite">{{ $quantity }}</span>
                            <button type="button" class="qty-btn" aria-label="Tambah" wire:click="incrementQuantity">
                                <x-customer.icon name="plus" />
                            </button>
                        </div>
                    </div>
                </div>

                <div class="border-t border-rule px-4 pb-4 pt-3">
                    <button type="button" class="btn btn-primary btn-block" wire:click="addToCart" wire:loading.attr="disabled">
                        Tambah ke keranjang · <span class="tabular-nums">Rp {{ number_format($this->modal_total_price, 0, ',', '.') }}</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    @if ($cartCount > 0)
        <div class="dock">
            <a href="{{ route('customer.cart') }}" wire:navigate class="btn btn-primary btn-block justify-between">
                <span class="inline-flex items-center gap-2">
                    <x-customer.icon name="cart" /> Lihat keranjang <span class="count">{{ $cartCount }}</span>
                </span>
                <span class="tabular-nums">Rp {{ number_format($cartTotal, 0, ',', '.') }}</span>
            </a>
            @if (config('payment.tax_rate') > 0)
                <p class="mt-1 text-center text-xs text-muted">Sudah termasuk pajak {{ config('payment.tax_rate') + 0 }}%</p>
            @endif
        </div>
    @endif
</div>
