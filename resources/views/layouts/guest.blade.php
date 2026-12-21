<!DOCTYPE html>
<html lang="id" class="bg-paper-2">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="theme-color" content="#E7E4DB">

        <title>{{ config('payment.manual.merchant_name') }} · Staf</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=dm-mono:400,500|dm-sans:400,500,700|young-serif:400&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-paper-2 font-body text-ink antialiased">
        <div class="flex min-h-dvh flex-col items-center justify-center px-4 py-10">
            <a href="/" wire:navigate class="grid justify-items-center gap-2">
                <img src="{{ asset('img/symbol.svg') }}" alt="" width="80" height="80" class="h-20 w-20 object-contain">
                <span class="font-display text-[1.728rem] tracking-[-0.02em]">{{ config('payment.manual.merchant_name') }}</span>
            </a>

            <div class="mt-6 w-full max-w-md rounded-card border border-rule bg-surface p-6 sm:p-8">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
