@php $name = config('payment.manual.merchant_name'); @endphp
<!DOCTYPE html>
<html lang="id" class="scroll-smooth bg-paper">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#F4F2EC">
    <title>Menu {{ $name }}</title>
    <meta name="description" content="Daftar menu dan harga {{ $name }}. Pesan dari meja lewat kode QR, bayar dengan QRIS.">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=dm-sans:400,500,700|young-serif:400&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-paper font-body text-ink antialiased [-webkit-tap-highlight-color:transparent]">
    <div class="sticky top-0 z-30 border-b border-rule bg-paper">
        <div class="mx-auto max-w-[1080px]">
            <header class="bar static">
                <a href="{{ route('home') }}" class="bar-title">{{ $name }}</a>
                {{-- Tamu yang belum login otomatis diarahkan ke halaman login. --}}
                <a href="{{ route('dashboard') }}" class="btn btn-ghost btn-sm shrink-0">{{ auth()->check() ? 'Dashboard' : 'Masuk staf' }}</a>
            </header>

            @if ($categories->isNotEmpty())
                <nav class="tabs border-b-0" aria-label="Kategori menu">
                    @foreach ($categories as $category)
                        <a href="#kategori-{{ $category->id }}" class="tab inline-flex items-center">{{ $category->name }}</a>
                    @endforeach
                </nav>
            @endif
        </div>
    </div>

    <main class="mx-auto max-w-[1080px] px-4 pb-10">
        <div class="menu-cover">
            <img src="{{ asset('img/menu-cover.webp') }}" alt="Es kopi susu dan croissant di meja abu-abu dekat jendela" width="1290" height="780" fetchpriority="high" decoding="async" class="md:!h-[420px] md:object-cover md:object-[50%_70%]">
            <h1 class="menu-cover-text md:top-12 md:text-[3.2rem] md:leading-[1.05] md:tracking-[-0.02em]">Pesan dari meja, kami antar</h1>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-4">
            <p class="max-w-prose text-ink-2">Ini daftar menu dan harganya. Untuk memesan, scan kode QR di meja.</p>
            @if (session('table_id'))
                <a href="{{ route('customer.menu') }}" class="btn btn-primary">Lanjut pesan dari Meja {{ session('table_number') }}</a>
            @endif
        </div>

        @forelse ($categories as $category)
            <section id="kategori-{{ $category->id }}" class="scroll-mt-36" aria-labelledby="judul-{{ $category->id }}">
                <h2 id="judul-{{ $category->id }}" class="sub">{{ $category->name }}</h2>

                <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($category->products as $product)
                        <li class="product {{ $product->is_available ? '' : 'is-out' }} {{ $product->image ? '' : 'no-img' }}">
                            @if ($product->image)
                                <div class="product-photo">
                                    <img src="{{ Storage::url($product->image) }}" alt="" width="96" height="96" loading="lazy" decoding="async">
                                </div>
                            @endif
                            <div class="product-main">
                                <h3 class="product-name">{{ $product->name }}</h3>
                                @if ($product->description)
                                    <p class="product-desc">{{ $product->description }}</p>
                                @endif
                            </div>
                            <div class="product-act">
                                <span class="product-price">{{ $product->formatted_price }}</span>
                                @unless ($product->is_available)
                                    <span class="badge-out">Habis</span>
                                @endunless
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="empty-title py-16">Menu belum tersedia</p>
        @endforelse
    </main>

    <footer class="border-t border-rule">
        <p class="mx-auto max-w-[1080px] px-4 py-6 text-sm text-muted">{{ $name }} adalah kafe fiktif untuk project portofolio. Foto menunya dibuat dengan AI.</p>
    </footer>
</body>
</html>
