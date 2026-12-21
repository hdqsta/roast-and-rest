{{-- Dialog konfirmasi bertema, dipakai window.appConfirm() dan semua wire:confirm (lihat resources/js/app.js). --}}
<dialog id="rr-confirm" class="confirm-dialog" aria-labelledby="rr-confirm-title" aria-describedby="rr-confirm-message">
    <form method="dialog" class="grid gap-5">
        <div class="grid gap-2">
            <h2 id="rr-confirm-title" class="font-display text-[1.44rem] leading-tight tracking-[-0.02em]">Konfirmasi</h2>
            <p id="rr-confirm-message" data-confirm-message class="text-ink-2"></p>
        </div>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="submit" value="cancel" class="btn btn-secondary btn-sm">Batal</button>
            <button type="submit" value="ok" data-confirm-ok class="btn btn-primary btn-sm" autofocus>Ya, lanjutkan</button>
        </div>
    </form>
</dialog>
