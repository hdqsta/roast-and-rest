<div>
    <div class="page-head">
        <div>
            <h1 class="page-title">Akun staf</h1>
            <p class="page-lead">Pendaftaran publik ditutup. Buat akun kasir, barista, dan admin di sini, lalu atur perannya.</p>
        </div>
        <button type="button" wire:click="openCreateStaffModal" class="btn btn-primary btn-sm">Tambah akun</button>
    </div>

    <x-staff.flash />

    @if ($activeAdminCount <= 1)
        <p class="flash border-focus">
            Hanya ada <strong>{{ $activeAdminCount }}</strong> admin aktif. Tambahkan admin kedua supaya pengaturan tetap bisa diubah kalau akun ini bermasalah.
        </p>
    @endif

    <div class="mb-4 grid gap-3 lg:flex lg:items-center lg:justify-between">
        <div class="-mx-4 flex gap-2 overflow-x-auto px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0" role="group" aria-label="Saring peran">
            <button type="button" wire:click="$set('roleFilter', '')" class="chip" aria-pressed="{{ $roleFilter === '' ? 'true' : 'false' }}">Semua peran</button>
            @foreach ($roles as $roleOption)
                <button type="button" wire:key="role-filter-{{ $roleOption->value }}" wire:click="$set('roleFilter', '{{ $roleOption->value }}')" class="chip" aria-pressed="{{ $roleFilter === $roleOption->value ? 'true' : 'false' }}">
                    {{ $roleOption->label() }}
                </button>
            @endforeach
        </div>

        <label class="w-full lg:w-72 lg:shrink-0">
            <span class="sr-only">Cari staf</span>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama, username, atau email" class="input py-2">
        </label>
    </div>

    <section class="panel px-4 md:px-5">
        <ul class="manage-list border-t-0">
            @forelse ($staffMembers as $member)
                <li wire:key="staff-row-{{ $member->id }}" class="manage-row last:border-b-0">
                    <div class="min-w-0 flex-1 basis-56">
                        <p class="line-name flex flex-wrap items-center gap-2">
                            {{ $member->name }}
                            @if ($member->is(auth()->user()))
                                <span class="pill">Anda</span>
                            @endif
                        </p>
                        <p class="truncate text-sm text-muted">{{ $member->username ? '@'.$member->username : 'Belum ada username' }}</p>
                        <p class="truncate text-sm text-muted">{{ $member->email }}</p>
                    </div>

                    <span class="pill {{ $member->role === \App\Enums\UserRole::Admin ? 'pill-accent' : '' }}">{{ $member->roleLabel() }}</span>

                    <div class="flex items-center gap-1">
                        <x-staff.switch :on="$member->is_active" :label="$member->name" on-text="Aktif" off-text="Nonaktif" wire:click="toggleStaffStatus({{ $member->id }})" />
                        <button type="button" wire:click="openEditStaffModal({{ $member->id }})" class="btn btn-ghost btn-sm">Edit</button>
                        <button type="button" wire:click="deleteStaff({{ $member->id }})" wire:confirm="Hapus akun {{ $member->name }}?" class="btn btn-ghost btn-sm text-error">Hapus</button>
                    </div>
                </li>
            @empty
                <li class="py-10 text-center">
                    <p class="empty-title">Tidak ada akun yang cocok</p>
                    <p class="mt-1 text-sm text-muted">Ubah pencarian atau tambah akun staf baru.</p>
                </li>
            @endforelse
        </ul>
    </section>

    {{ $staffMembers->links('staff.pagination') }}

    @if ($showStaffModal)
        <x-staff.modal :title="$editingStaffId ? 'Edit akun staf' : 'Tambah akun staf'" close="showStaffModal">
            <form wire:submit="saveStaff">
                <div class="modal-body">
                    <div>
                        <label for="s-name" class="field-label">Nama lengkap</label>
                        <input id="s-name" wire:model="name" type="text" placeholder="Contoh: Sari Kasir" class="input" required>
                        <x-input-error :messages="$errors->get('name')" class="mt-1" />
                    </div>

                    <div>
                        <label for="s-username" class="field-label">Username</label>
                        <input id="s-username" wire:model="username" type="text" placeholder="Contoh: sari" class="input" autocapitalize="none" spellcheck="false" required>
                        <p class="mt-1 text-xs text-muted">Dipakai untuk masuk. Huruf kecil, angka, titik, garis bawah, atau strip.</p>
                        <x-input-error :messages="$errors->get('username')" class="mt-1" />
                    </div>

                    <div>
                        <label for="s-email" class="field-label">Email</label>
                        <input id="s-email" wire:model="email" type="email" placeholder="nama@roastandrest.test" class="input" required>
                        <x-input-error :messages="$errors->get('email')" class="mt-1" />
                    </div>

                    <div>
                        <label for="s-role" class="field-label">Peran</label>
                        <x-select id="s-role" model="role" placeholder="Pilih peran"
                            :options="collect($roles)->map(fn ($r) => ['value' => $r->value, 'label' => $r->label()])->all()" />
                        <x-input-error :messages="$errors->get('role')" class="mt-1" />
                    </div>

                    <div class="grid gap-3 sm:grid-cols-2">
                        <div>
                            <label for="s-pass" class="field-label">Kata sandi{{ $editingStaffId ? ' (opsional)' : '' }}</label>
                            <input id="s-pass" wire:model="password" type="password" autocomplete="new-password" class="input">
                            <x-input-error :messages="$errors->get('password')" class="mt-1" />
                        </div>
                        <div>
                            <label for="s-pass2" class="field-label">Ulangi kata sandi</label>
                            <input id="s-pass2" wire:model="password_confirmation" type="password" autocomplete="new-password" class="input">
                        </div>
                    </div>

                    @if ($editingStaffId)
                        <p class="text-sm text-muted">Kosongkan kata sandi kalau tidak ingin mengubahnya.</p>
                    @endif

                    <label class="flex min-h-[44px] items-center gap-3">
                        <input wire:model="is_active" type="checkbox" class="check">
                        <span class="font-medium">Akun aktif (bisa login)</span>
                    </label>
                </div>

                <div class="modal-foot">
                    <button type="button" wire:click="$set('showStaffModal', false)" class="btn btn-secondary btn-sm">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan akun</button>
                </div>
            </form>
        </x-staff.modal>
    @endif
</div>
