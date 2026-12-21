<div>
    <div class="page-head">
        <div>
            <h1 class="page-title">Modifier</h1>
            <p class="page-lead">Pilihan tambahan per produk: suhu, rasa, add-on, saus, dan sides.</p>
        </div>
        <button type="button" wire:click="openCreateGroupModal" class="btn btn-primary btn-sm">Tambah grup</button>
    </div>

    <x-staff.flash />

    <div class="grid gap-4 lg:grid-cols-2">
        @forelse ($modifierGroups as $group)
            <section wire:key="group-card-{{ $group->id }}" class="panel px-4 pt-4 md:px-5" aria-labelledby="group-{{ $group->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="group-{{ $group->id }}" class="font-display text-[1.44rem] leading-tight tracking-[-0.02em]">{{ $group->name }}</h2>
                        <div class="mt-1 flex flex-wrap gap-2">
                            <span class="pill {{ $group->is_required ? 'pill-accent' : '' }}">{{ $group->is_required ? 'Wajib' : 'Opsional' }}</span>
                            <span class="pill">Pilih {{ $group->min_select }} sampai {{ $group->max_select }}</span>
                            <span class="pill">{{ $group->products->count() }} produk</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <button type="button" wire:click="openCreateOptionModal({{ $group->id }})" class="btn btn-secondary btn-sm">Tambah opsi</button>
                        <button type="button" wire:click="openEditGroupModal({{ $group->id }})" class="btn btn-ghost btn-sm">Edit</button>
                        <button type="button" wire:click="deleteGroup({{ $group->id }})" wire:confirm="Hapus grup modifier '{{ $group->name }}'?" class="btn btn-ghost btn-sm text-error">Hapus</button>
                    </div>
                </div>

                <ul class="manage-list mt-3">
                    @forelse ($group->options as $option)
                        <li wire:key="opt-row-{{ $option->id }}" class="manage-row last:border-b-0">
                            <div class="min-w-0">
                                <p class="line-name {{ $option->is_available ? '' : 'text-muted' }}">{{ $option->name }}</p>
                                <p class="text-sm text-muted tabular-nums">{{ $option->formatted_price_delta }} · urutan {{ $option->sort_order }}</p>
                            </div>
                            <div class="flex items-center gap-1">
                                <x-staff.switch :on="$option->is_available" :label="$option->name" wire:click="toggleOptionAvailability({{ $option->id }})" />
                                <button type="button" wire:click="openEditOptionModal({{ $option->id }})" class="btn btn-ghost btn-sm">Edit</button>
                                <button type="button" wire:click="deleteOption({{ $option->id }})" wire:confirm="Hapus opsi '{{ $option->name }}'?" class="btn btn-ghost btn-sm text-error">Hapus</button>
                            </div>
                        </li>
                    @empty
                        <li class="py-4 text-sm text-muted">Belum ada opsi. Klik "Tambah opsi".</li>
                    @endforelse
                </ul>
            </section>
        @empty
            <div class="panel col-span-full p-8 text-center">
                <p class="empty-title">Belum ada grup modifier</p>
                <p class="mt-1 text-sm text-muted">Buat grup seperti "Suhu", "Rasa", atau "Add-on".</p>
            </div>
        @endforelse
    </div>

    @if ($showGroupModal)
        <x-staff.modal :title="$editingGroupId ? 'Edit grup modifier' : 'Tambah grup modifier'" close="showGroupModal" width="sm:max-w-md">
            <form wire:submit="saveGroup">
                <div class="modal-body">
                    <div>
                        <label for="g-name" class="field-label">Nama grup</label>
                        <input id="g-name" wire:model="groupName" type="text" placeholder="Contoh: Suhu" class="input" required>
                        <x-input-error :messages="$errors->get('groupName')" class="mt-1" />
                    </div>

                    <label class="flex items-start gap-3">
                        <input wire:model="isRequired" type="checkbox" class="check mt-0.5">
                        <span>
                            <span class="block font-medium">Wajib dipilih pelanggan</span>
                            <span class="block text-sm text-muted">Pelanggan tidak bisa lanjut sebelum memilih opsi di grup ini.</span>
                        </span>
                    </label>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="g-min" class="field-label">Min. pilihan</label>
                            <input id="g-min" wire:model="minSelect" type="number" min="0" class="input" required>
                            <x-input-error :messages="$errors->get('minSelect')" class="mt-1" />
                        </div>
                        <div>
                            <label for="g-max" class="field-label">Maks. pilihan</label>
                            <input id="g-max" wire:model="maxSelect" type="number" min="1" class="input" required>
                            <x-input-error :messages="$errors->get('maxSelect')" class="mt-1" />
                        </div>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" wire:click="$set('showGroupModal', false)" class="btn btn-secondary btn-sm">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan grup</button>
                </div>
            </form>
        </x-staff.modal>
    @endif

    @if ($showOptionModal)
        <x-staff.modal :title="$editingOptionId ? 'Edit opsi' : 'Tambah opsi'" close="showOptionModal" width="sm:max-w-md">
            <form wire:submit="saveOption">
                <div class="modal-body">
                    <div>
                        <label for="o-name" class="field-label">Nama opsi</label>
                        <input id="o-name" wire:model="optionName" type="text" placeholder="Contoh: Less sugar" class="input" required>
                        <x-input-error :messages="$errors->get('optionName')" class="mt-1" />
                    </div>

                    <div>
                        <label for="o-price" class="field-label">Tambahan harga (Rp)</label>
                        <input id="o-price" wire:model="priceDelta" type="number" step="1000" placeholder="0" class="input" required>
                        <p class="mt-1 text-sm text-muted">Isi 0 kalau tidak ada biaya tambahan.</p>
                        <x-input-error :messages="$errors->get('priceDelta')" class="mt-1" />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="o-sort" class="field-label">Urutan tampil</label>
                            <input id="o-sort" wire:model="optionSortOrder" type="number" min="0" class="input">
                        </div>
                        <label class="flex min-h-[44px] items-center gap-3 self-end">
                            <input wire:model="optionIsAvailable" type="checkbox" class="check">
                            <span class="font-medium">Tersedia</span>
                        </label>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" wire:click="$set('showOptionModal', false)" class="btn btn-secondary btn-sm">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan opsi</button>
                </div>
            </form>
        </x-staff.modal>
    @endif
</div>
