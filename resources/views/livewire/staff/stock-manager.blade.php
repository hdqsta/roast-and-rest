<div>
    <div class="page-head">
        <div>
            <h1 class="page-title">Stok</h1>
            <p class="page-lead">Tandai menu atau pilihan yang habis. Pelanggan langsung melihatnya sebagai "Habis".</p>
        </div>
        <div class="grid w-full gap-2 sm:w-auto sm:grid-cols-[14rem_18rem]">
            <x-select model="filter" live label="Tampilkan"
                :options="[
                    ['value' => '', 'label' => 'Semua'],
                    ['heading' => 'Menu per kategori'],
                    ...$allCategories->map(fn ($cat) => ['value' => (string) $cat->id, 'label' => $cat->name, 'indent' => true])->all(),
                    ['heading' => 'Lainnya'],
                    ['value' => 'pilihan', 'label' => 'Pilihan & add-on'],
                ]" />
            <label>
                <span class="sr-only">Cari menu atau pilihan</span>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari menu atau pilihan" class="input py-2">
            </label>
        </div>
    </div>

    <div @class(['grid items-start gap-4', 'lg:grid-cols-2' => ! $single])>
        <div class="grid gap-4">
            @foreach ($categories as $category)
                <section wire:key="stock-cat-{{ $category->id }}" class="panel px-4 pt-3 md:px-5" aria-labelledby="stock-cat-{{ $category->id }}">
                    <h2 id="stock-cat-{{ $category->id }}" class="col-title px-0">{{ $category->name }}</h2>
                    <ul class="manage-list mt-2">
                        @foreach ($category->products as $product)
                            <li wire:key="stock-prod-{{ $product->id }}" class="manage-row flex-nowrap last:border-b-0">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div class="stock-photo">
                                        @if ($product->image)
                                            <img src="{{ Storage::url($product->image) }}" alt="" width="56" height="56" loading="lazy" decoding="async" @class(['grayscale opacity-55' => ! $product->is_available])>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <p class="line-name {{ $product->is_available ? '' : 'text-muted' }}">{{ $product->name }}</p>
                                        <p class="text-sm text-muted tabular-nums">{{ $product->formatted_price }}</p>
                                    </div>
                                </div>
                                <x-staff.switch class="shrink-0" :on="$product->is_available" :label="$product->name" wire:click="toggleProduct({{ $product->id }})" />
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        <div class="grid gap-4">
            @foreach ($groups as $group)
                <section wire:key="stock-group-{{ $group->id }}" class="panel px-4 pt-3 md:px-5" aria-labelledby="stock-group-{{ $group->id }}">
                    <h2 id="stock-group-{{ $group->id }}" class="col-title px-0">Pilihan {{ $group->name }}</h2>
                    <ul class="manage-list mt-2">
                        @foreach ($group->options as $option)
                            <li wire:key="stock-opt-{{ $option->id }}" class="manage-row flex-nowrap last:border-b-0">
                                <p class="line-name min-w-0 {{ $option->is_available ? '' : 'text-muted' }}">{{ $option->name }}</p>
                                <x-staff.switch class="shrink-0" :on="$option->is_available" :label="$option->name" wire:click="toggleOption({{ $option->id }})" />
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>

        @if ($categories->isEmpty() && $groups->isEmpty())
            <p class="panel col-span-full p-8 text-center text-muted">Tidak ada menu atau pilihan yang cocok.</p>
        @endif
    </div>
</div>
