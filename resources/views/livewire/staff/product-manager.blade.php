<div>
    <div class="page-head">
        <div>
            <h1 class="page-title">Produk</h1>
            <p class="page-lead">Menu, harga, foto, dan kategori. Untuk menandai menu habis, buka <a href="{{ route('staff.stock') }}" wire:navigate class="font-bold text-ink underline">Stok</a>.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="openCategoryModal" class="btn btn-secondary btn-sm">Kelola kategori</button>
            <button type="button" wire:click="openCreateProductModal" class="btn btn-primary btn-sm">Tambah produk</button>
        </div>
    </div>

    <x-staff.flash />

    <div class="mb-4 grid gap-3 lg:flex lg:items-center lg:justify-between">
        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0" role="group" aria-label="Saring kategori">
            <button type="button" wire:click="$set('selectedCategory', null)" class="chip" aria-pressed="{{ is_null($selectedCategory) ? 'true' : 'false' }}">
                Semua <span class="tabular-nums">{{ \App\Models\Product::count() }}</span>
            </button>
            @foreach ($categories as $cat)
                <button type="button" wire:key="cat-btn-{{ $cat->id }}" wire:click="$set('selectedCategory', {{ $cat->id }})" class="chip" aria-pressed="{{ $selectedCategory === $cat->id ? 'true' : 'false' }}">
                    {{ $cat->name }} <span class="tabular-nums">{{ $cat->products_count }}</span>
                </button>
            @endforeach
        </div>

        <label class="w-full lg:w-72 lg:shrink-0">
            <span class="sr-only">Cari produk</span>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama menu" class="input py-2">
        </label>
    </div>

    <section class="panel px-4 md:px-5">
        <ul class="manage-list border-t-0">
            @forelse ($products as $product)
                <li wire:key="prod-{{ $product->id }}" class="manage-row last:border-b-0">
                    <div class="flex min-w-0 flex-1 basis-64 items-center gap-3">
                        <div class="h-14 w-14 shrink-0 overflow-hidden rounded-ctl bg-photo">
                            @if ($product->image)
                                <img src="{{ Storage::url($product->image) }}" alt="" class="h-full w-full object-cover {{ $product->is_available ? '' : 'grayscale opacity-55' }}" loading="lazy">
                            @endif
                        </div>
                        <div class="min-w-0">
                            <p class="line-name {{ $product->is_available ? '' : 'text-muted' }}">{{ $product->name }}</p>
                            <p class="text-sm text-muted">
                                <span class="tabular-nums">{{ $product->formatted_price }}</span> · {{ $product->category->name }}
                            </p>
                            <p class="text-xs text-muted">
                                {{ $product->modifierGroups->isNotEmpty() ? $product->modifierGroups->pluck('name')->join(', ') : 'Tanpa modifier' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-1">
                        @unless ($product->is_available)
                            <span class="pill">Habis</span>
                        @endunless
                        <button type="button" wire:click="openEditProductModal({{ $product->id }})" class="btn btn-ghost btn-sm">Edit</button>
                        <button type="button" wire:click="deleteProduct({{ $product->id }})" wire:confirm="Yakin ingin menghapus produk '{{ $product->name }}'?" class="btn btn-ghost btn-sm text-error">Hapus</button>
                    </div>
                </li>
            @empty
                <li class="py-10 text-center">
                    <p class="empty-title">Belum ada produk</p>
                    <p class="mt-1 text-sm text-muted">Tambah kategori dulu, lalu klik "Tambah produk".</p>
                </li>
            @endforelse
        </ul>
    </section>

    {{ $products->links('staff.pagination') }}

    @if ($showProductModal)
        <x-staff.modal :title="$editingProductId ? 'Edit produk' : 'Tambah produk'" close="showProductModal" width="sm:max-w-2xl">
            <form wire:submit="saveProduct">
                <div class="modal-body sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="p-name" class="field-label">Nama produk</label>
                        <input id="p-name" wire:model="name" type="text" placeholder="Contoh: Kopi Susu Gula Aren" class="input" required>
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>

                    <div>
                        <label for="p-cat" class="field-label">Kategori</label>
                        <x-select id="p-cat" model="category_id" placeholder="Pilih kategori"
                            :options="$categories->map(fn ($cat) => ['value' => (string) $cat->id, 'label' => $cat->name])->all()" />
                        <x-input-error :messages="$errors->get('category_id')" class="mt-1" />
                    </div>

                    <div>
                        <label for="p-price" class="field-label">Harga (Rp, sebelum pajak)</label>
                        <input id="p-price" wire:model="price" type="number" step="1000" min="0" placeholder="25000" class="input" required>
                        <x-input-error :messages="$errors->get('price')" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="p-desc" class="field-label">Deskripsi singkat</label>
                        <textarea id="p-desc" wire:model="description" rows="2" placeholder="Cita rasa atau komposisi" class="input"></textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-1" />
                    </div>

                    <div class="sm:col-span-2">
                        <label for="p-image" class="field-label">Foto produk (maks. 2 MB)</label>
                        <input id="p-image" wire:model="image" type="file" accept="image/*" class="w-full text-sm text-muted file:mr-3 file:min-h-[44px] file:rounded-ctl file:border file:border-ink-2 file:bg-transparent file:px-4 file:font-bold file:text-ink hover:file:bg-paper-2">
                        <p wire:loading wire:target="image" class="mt-1 text-sm text-muted">Mengunggah foto...</p>
                        <x-input-error :messages="$errors->get('image')" class="mt-1" />

                        @if ($image)
                            @php
                                $previewUrl = null;
                                try {
                                    if (is_object($image) && method_exists($image, 'isPreviewable') && $image->isPreviewable()) {
                                        $previewUrl = $image->temporaryUrl();
                                    }
                                } catch (\Throwable $e) {
                                    $previewUrl = null;
                                }
                            @endphp
                            <div class="mt-2 flex items-center gap-3">
                                @if ($previewUrl)
                                    <img src="{{ $previewUrl }}" alt="Pratinjau foto baru" class="h-16 w-16 rounded-ctl border border-rule object-cover">
                                @else
                                    <span class="text-sm">Foto siap diunggah: {{ method_exists($image, 'getClientOriginalName') ? $image->getClientOriginalName() : 'file terpilih' }}</span>
                                @endif
                                <button type="button" wire:click="$set('image', null)" class="link-danger text-sm">Hapus</button>
                            </div>
                        @elseif ($existingImage)
                            <div class="mt-2 flex items-center gap-3">
                                <img src="{{ Storage::url($existingImage) }}" alt="Foto saat ini" class="h-16 w-16 rounded-ctl border border-rule object-cover">
                                <span class="text-sm text-muted">Foto saat ini</span>
                            </div>
                        @endif
                    </div>

                    <div>
                        <label for="p-sort" class="field-label">Urutan tampil</label>
                        <input id="p-sort" wire:model="sort_order" type="number" min="0" class="input">
                        <x-input-error :messages="$errors->get('sort_order')" class="mt-1" />
                    </div>

                    <fieldset class="sm:col-span-2">
                        <legend class="field-label">Grup modifier</legend>
                        <div class="grid gap-1 sm:grid-cols-2">
                            @foreach ($modifierGroups as $group)
                                <label wire:key="mg-check-{{ $group->id }}" class="flex min-h-[44px] items-start gap-3 rounded-ctl p-2 hover:bg-paper-2">
                                    <input type="checkbox" wire:model="selectedModifierGroups" value="{{ $group->id }}" class="check mt-0.5">
                                    <span>
                                        <span class="block font-medium">{{ $group->name }}</span>
                                        <span class="block text-xs text-muted">{{ $group->is_required ? 'Wajib' : 'Opsional' }}, pilih {{ $group->min_select }} sampai {{ $group->max_select }}</span>
                                    </span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                </div>

                <div class="modal-foot">
                    <button type="button" wire:click="$set('showProductModal', false)" class="btn btn-secondary btn-sm">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan produk</button>
                </div>
            </form>
        </x-staff.modal>
    @endif

    @if ($showCategoryModal)
        <x-staff.modal title="Kategori menu" close="showCategoryModal">
            <div class="modal-body">
                <p class="text-sm text-muted">Seret kategori untuk mengatur urutan di menu pelanggan.</p>
                {{-- Drag & drop bawaan browser; tombol pegangan juga bisa digeser pakai panah atas/bawah. --}}
                <ul class="manage-list max-h-64 overflow-y-auto"
                    x-data="{
                        drag: null,
                        over: null,
                        ids() { return [...$el.querySelectorAll('[data-cat]')].map(li => +li.dataset.cat) },
                        move(id, to) {
                            const ids = this.ids().filter(i => i !== id);
                            ids.splice(Math.max(0, Math.min(to, ids.length)), 0, id);
                            $wire.reorderCategories(ids);
                        },
                        dropOn(target) {
                            if (this.drag !== null && this.drag !== target) this.move(this.drag, this.ids().indexOf(target));
                            this.drag = this.over = null;
                        },
                    }">
                    @foreach ($categories as $cat)
                        <li wire:key="cat-list-{{ $cat->id }}" data-cat="{{ $cat->id }}" class="manage-row sortable-row" draggable="true"
                            x-on:dragstart="drag = {{ $cat->id }}; $event.dataTransfer.effectAllowed = 'move'"
                            x-on:dragend="drag = over = null"
                            x-on:dragover.prevent="over = {{ $cat->id }}"
                            x-on:drop.prevent="dropOn({{ $cat->id }})"
                            x-bind:class="{ 'is-dragging': drag === {{ $cat->id }}, 'is-over': over === {{ $cat->id }} && drag !== {{ $cat->id }} }">
                            <div class="flex min-w-0 items-center gap-2">
                                <button type="button" class="drag-handle" aria-label="Geser {{ $cat->name }} (panah atas atau bawah)"
                                    x-on:keydown.arrow-up.prevent="move({{ $cat->id }}, ids().indexOf({{ $cat->id }}) - 1)"
                                    x-on:keydown.arrow-down.prevent="move({{ $cat->id }}, ids().indexOf({{ $cat->id }}) + 1)">
                                    <x-customer.icon name="grip" />
                                </button>
                                <div class="min-w-0">
                                    <p class="line-name">{{ $cat->name }}</p>
                                    <p class="text-xs text-muted">{{ $cat->products_count }} produk{{ $cat->is_active ? '' : ', nonaktif' }}</p>
                                </div>
                            </div>
                            <div class="flex gap-1">
                                <button type="button" wire:click="openEditCategory({{ $cat->id }})" class="btn btn-ghost btn-sm">Edit</button>
                                <button type="button" wire:click="deleteCategory({{ $cat->id }})" wire:confirm="Hapus kategori '{{ $cat->name }}'?" class="btn btn-ghost btn-sm text-error">Hapus</button>
                            </div>
                        </li>
                    @endforeach
                </ul>

                <form wire:submit="saveCategory" class="grid gap-3">
                    <h3 class="sub mt-0">{{ $editingCategoryId ? 'Edit kategori' : 'Tambah kategori' }}</h3>

                    <div>
                        <label for="c-name" class="field-label">Nama kategori</label>
                        <input id="c-name" wire:model="categoryName" type="text" placeholder="Contoh: Signature Drink" class="input" required>
                        <x-input-error :messages="$errors->get('categoryName')" class="mt-1" />
                    </div>

                    <div>
                        <label class="flex min-h-[44px] items-center gap-3">
                            <input wire:model="categoryIsActive" type="checkbox" class="check">
                            <span class="font-medium">Aktif</span>
                        </label>
                    </div>

                    <div class="flex justify-end gap-2">
                        @if ($editingCategoryId)
                            <button type="button" wire:click="openCategoryModal" class="btn btn-secondary btn-sm">Batal edit</button>
                        @endif
                        <button type="submit" class="btn btn-primary btn-sm">{{ $editingCategoryId ? 'Simpan perubahan' : 'Tambah kategori' }}</button>
                    </div>
                </form>
            </div>
        </x-staff.modal>
    @endif
</div>
