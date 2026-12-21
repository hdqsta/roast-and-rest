<!DOCTYPE html>
<html lang="id" class="bg-paper-2">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#F4F2EC">

    <title>{{ config('payment.manual.merchant_name') }}</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-mono:400,500|dm-sans:400,500,700|young-serif:400&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-paper-2 font-body text-ink antialiased [-webkit-tap-highlight-color:transparent]">
    <div class="relative mx-auto flex min-h-dvh w-full max-w-[430px] flex-col bg-paper">
        {{ $slot }}
    </div>

    <x-confirm-dialog />
</body>
</html>
