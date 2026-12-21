<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR meja {{ $tables->count() === 1 ? $tables->first()->number : '' }} · {{ config('payment.manual.merchant_name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,700|young-serif:400&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css'])
    <style>
        /* Kartu A6 (empat per halaman A4), dicetak atau disimpan PDF dari browser. */
        @page { size: A4; margin: 10mm; }
        .qr-sheet { display: grid; grid-template-columns: repeat(auto-fill, minmax(90mm, 1fr)); gap: 6mm; }
        .qr-card { break-inside: avoid; height: 132mm; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .qr-sheet { grid-template-columns: 1fr 1fr; padding: 0; }
            .qr-card { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body class="bg-paper-2 font-body text-ink antialiased">
    <div class="no-print sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 border-b border-rule bg-paper px-4 py-3">
        <p class="text-sm text-ink-2">
            {{ $tables->count() }} kartu QR. Klik <strong>Cetak</strong>, lalu pilih printer atau <strong>Simpan sebagai PDF</strong>.
        </p>
        <button type="button" onclick="window.print()" class="btn btn-primary btn-sm">Cetak / simpan PDF</button>
    </div>

    <main class="qr-sheet p-4">
        @foreach ($tables as $table)
            <section class="qr-card flex flex-col items-center justify-between rounded-card border border-rule bg-receipt p-6 text-center">
                <div class="grid justify-items-center gap-2">
                    <img src="{{ asset('img/symbol.svg') }}" alt="" width="56" height="56" class="h-14 w-14 object-contain">
                    <p class="font-display text-[1.728rem] leading-tight tracking-[-0.02em]">{{ config('payment.manual.merchant_name') }}</p>
                    <p class="text-sm text-muted">Pindai untuk pesan dan bayar</p>
                </div>
                <div class="h-[60mm] w-[60mm] rounded-card border-2 border-ink bg-receipt p-2 [&>svg]:h-full [&>svg]:w-full" role="img" aria-label="QR meja {{ $table->number }}">
                    {!! \App\Support\QrCode::brandedSvg($table->entryUrl(), 480) !!}
                </div>
                <div class="grid gap-1">
                    <p class="font-display text-[2.074rem] leading-none tracking-[-0.02em]">Meja {{ $table->number }}</p>
                    <p class="text-xs text-muted">Buka kamera HP, pindai kode, pilih menu, lalu bayar dari meja.</p>
                </div>
            </section>
        @endforeach
    </main>
</body>
</html>
