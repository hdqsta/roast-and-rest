{{-- Paginasi Livewire: $paginator->links('staff.pagination') --}}
<div>
    @if ($paginator->hasPages())
        <nav aria-label="Halaman" class="mt-4 flex items-center justify-between gap-3">
            <button type="button" class="btn btn-secondary btn-sm" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" @disabled($paginator->onFirstPage())>
                Sebelumnya
            </button>
            <span class="text-sm text-muted tabular-nums">Halaman {{ $paginator->currentPage() }} dari {{ $paginator->lastPage() }}</span>
            <button type="button" class="btn btn-secondary btn-sm" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" @disabled(! $paginator->hasMorePages())>
                Berikutnya
            </button>
        </nav>
    @endif
</div>
