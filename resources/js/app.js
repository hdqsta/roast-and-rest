// Riwayat pesanan pelanggan di HP ini (hanya hari ini). Server tetap jadi sumber status;
// yang disimpan di sini cuma token pesanan, supaya daftar "Pesanan saya" bertahan
// walau sesi server habis.
window.guestOrders = {
    key: 'rr-orders',
    day() {
        const d = new Date();
        return `${d.getFullYear()}-${d.getMonth() + 1}-${d.getDate()}`;
    },
    today() {
        try {
            const saved = JSON.parse(localStorage.getItem(this.key) || 'null');
            return saved && saved.day === this.day() && Array.isArray(saved.tokens) ? saved.tokens : [];
        } catch (e) {
            return [];
        }
    },
    add(tokens) {
        const merged = [...new Set([...this.today(), ...tokens.filter(Boolean)])].slice(-20);
        try {
            localStorage.setItem(this.key, JSON.stringify({ day: this.day(), tokens: merged }));
        } catch (e) {
            // Mode privat atau penyimpanan diblokir: daftar tetap jalan lewat sesi server.
        }
        return merged;
    },
};

// Dialog konfirmasi bertema (komponen <x-confirm-dialog> di layout) pengganti confirm() bawaan browser.
// Tombol utama jadi merah ("Hapus" / "Batalkan") kalau pesannya tentang menghapus atau membatalkan.
window.appConfirm = (message) => new Promise((resolve) => {
    const dialog = document.getElementById('rr-confirm');
    if (!dialog || typeof dialog.showModal !== 'function') return resolve(window.confirm(message));

    const remove = /\b(hapus|menghapus)\b/i.test(message);
    const cancel = /\bbatalkan\b/i.test(message);
    const danger = remove || cancel;
    dialog.querySelector('[data-confirm-message]').textContent = message;
    const ok = dialog.querySelector('[data-confirm-ok]');
    ok.textContent = remove ? 'Hapus' : cancel ? 'Batalkan' : 'Ya, lanjutkan';
    ok.classList.toggle('btn-danger', danger);
    ok.classList.toggle('btn-primary', !danger);

    dialog.returnValue = '';
    dialog.addEventListener('close', () => resolve(dialog.returnValue === 'ok'), { once: true });
    dialog.showModal();
});

// shortcut: membelokkan hook internal Livewire 3 (el.__livewire_confirm) ke dialog di atas.
// Kalau Livewire mengganti nama hook ini saat upgrade, wire:confirm kembali ke confirm() bawaan
// browser (tetap berfungsi, cuma tampilannya polos). Cek lagi setelah upgrade Livewire.
Object.defineProperty(HTMLElement.prototype, '__livewire_confirm', {
    configurable: true,
    set() {
        const el = this;
        Object.defineProperty(el, '__livewire_confirm', {
            configurable: true,
            writable: true,
            value: (action, instead) => {
                const message = el.getAttribute('wire:confirm') || 'Yakin?';
                window.appConfirm(message).then((yes) => (yes ? action() : instead()));
            },
        });
    },
});
