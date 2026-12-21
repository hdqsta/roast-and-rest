<div>
    <div class="page-head">
        <div>
            <h1 class="page-title">Meja &amp; QR</h1>
            <p class="page-lead">Nomor meja dan QR untuk ditempel. Reset QR kalau kodenya bocor; QR lama langsung tidak berlaku.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('staff.tables.qr') }}" target="_blank" rel="noopener" class="btn btn-secondary btn-sm">Cetak semua QR</a>
            <button type="button" wire:click="openCreateTableModal" class="btn btn-primary btn-sm">Tambah meja</button>
        </div>
    </div>

    <x-staff.flash />

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @forelse ($tables as $table)
            <article wire:key="table-card-{{ $table->id }}" class="ocard content-start">
                <header class="ocard-head">
                    <h2 class="ocard-table">Meja {{ $table->number }}</h2>
                    <span class="text-sm text-muted tabular-nums">{{ $table->orders_count }} pesanan</span>
                </header>

                <div class="grid justify-items-center rounded-ctl border border-dashed border-rule bg-receipt p-3">
                    <div class="h-32 w-32 [&>svg]:h-full [&>svg]:w-full {{ $table->is_active ? '' : 'opacity-45' }}" role="img" aria-label="QR meja {{ $table->number }}">{!! \App\Support\QrCode::svg($table->entryUrl(), 160) !!}</div>
                </div>

                <p class="truncate font-mono text-xs text-muted">Token: {{ Str::limit($table->token, 18) }}</p>

                <div class="ocard-foot">
                    <x-staff.switch :on="$table->is_active" :label="'Meja '.$table->number" on-text="Aktif" off-text="Nonaktif" wire:click="toggleTableStatus({{ $table->id }})" />
                    <div class="ocard-actions">
                        <a href="{{ route('staff.tables.qr', ['table' => $table->id]) }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">Cetak kartu</a>
                        <a href="{{ route('staff.tables.qr.svg', $table) }}" class="btn btn-secondary btn-sm">Unduh SVG</a>
                    </div>
                    <div class="ocard-actions">
                        <button type="button" wire:click="regenerateToken({{ $table->id }})" wire:confirm="Buat token QR baru untuk Meja {{ $table->number }}? QR lama tidak akan berfungsi lagi." class="btn btn-secondary btn-sm">Reset QR</button>
                        <button type="button" wire:click="openEditTableModal({{ $table->id }})" class="btn btn-ghost btn-sm">Edit</button>
                        <button type="button" wire:click="deleteTable({{ $table->id }})" wire:confirm="Hapus Meja {{ $table->number }}?" class="btn btn-ghost btn-sm text-error">Hapus</button>
                    </div>
                </div>
            </article>
        @empty
            <div class="panel col-span-full p-8 text-center">
                <p class="empty-title">Belum ada meja</p>
                <p class="mt-1 text-sm text-muted">Tambah nomor meja untuk membuat QR pesanan.</p>
            </div>
        @endforelse
    </div>

    @if ($showTableModal)
        <x-staff.modal :title="$editingTableId ? 'Edit meja' : 'Tambah meja'" close="showTableModal" width="sm:max-w-md">
            <form wire:submit="saveTable">
                <div class="modal-body">
                    <div>
                        <label for="t-number" class="field-label">Nomor meja</label>
                        <input id="t-number" wire:model="number" type="text" placeholder="Contoh: 01 atau VIP-1" class="input" required>
                        <x-input-error :messages="$errors->get('number')" class="mt-1" />
                    </div>

                    <label class="flex min-h-[44px] items-center gap-3">
                        <input wire:model="isActive" type="checkbox" class="check">
                        <span class="font-medium">Meja aktif (bisa menerima pesanan)</span>
                    </label>
                </div>

                <div class="modal-foot">
                    <button type="button" wire:click="$set('showTableModal', false)" class="btn btn-secondary btn-sm">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan meja</button>
                </div>
            </form>
        </x-staff.modal>
    @endif
</div>
