<!DOCTYPE html>
<html lang="id" class="bg-paper-2">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Scan QR Meja - {{ config('payment.manual.merchant_name') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,700|young-serif:400&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-paper-2 font-body text-ink antialiased">
    <main class="mx-auto flex min-h-dvh w-full max-w-[430px] flex-col items-center justify-center gap-4 bg-paper px-6 py-10 text-center">
        <img src="{{ asset('img/logo.svg') }}" alt="{{ config('payment.manual.merchant_name') }}" width="180" height="229" class="h-auto w-44">
        <h1 class="font-display text-[1.728rem] leading-tight tracking-[-0.02em]">Scan QR Meja</h1>
        <p class="max-w-[22em] text-ink-2">
            {{ $message ?? 'Arahkan kamera HP ke kode QR yang ada di meja untuk mulai memesan.' }}
        </p>
        <ol class="grid gap-1 text-left text-sm text-muted">
            <li>1. Buka kamera HP.</li>
            <li>2. Scan kode QR di meja.</li>
            <li>3. Pilih menu, lalu bayar dengan QRIS.</li>
        </ol>
        <p class="text-sm text-muted">Perlu bantuan? Panggil staf kami.</p>
    </main>
</body>
</html>
