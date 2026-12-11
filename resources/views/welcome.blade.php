<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>MEMBERKU — Satu akun, banyak membership</title>
    <meta name="description" content="MEMBERKU membantu usaha mengelola membership dan program stamp, dan membantu konsumen memantau semua kartu member dalam satu akun.">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f6f1e7] text-[#14231d] antialiased selection:bg-[#f2b84b]/50">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded-full focus:bg-[#14231d] focus:px-4 focus:py-2 focus:text-sm focus:text-[#f6f1e7]">
        Lewati ke konten
    </a>

    <header class="sticky top-0 z-40 border-b border-[#14231d]/10 bg-[#f6f1e7]/90 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d] focus-visible:ring-offset-2 focus-visible:ring-offset-[#f6f1e7]" aria-label="MEMBERKU, ke beranda">
                <span aria-hidden="true" class="grid size-9 place-items-center rounded-full bg-[#14231d] text-sm font-semibold text-[#f2b84b]">M</span>
                <span class="text-sm font-semibold tracking-[0.18em]">MEMBERKU</span>
            </a>

            <nav aria-label="Navigasi utama" class="hidden items-center gap-6 text-sm text-[#14231d]/70 md:flex">
                <a href="#cara-kerja" class="hover:text-[#14231d] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d]">Cara kerja</a>
                <a href="#untuk-usaha" class="hover:text-[#14231d] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d]">Untuk usaha</a>
                <a href="#keamanan" class="hover:text-[#14231d] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d]">Keamanan</a>
            </nav>

            <div class="flex items-center gap-2">
                @auth
                    <a href="{{ url('/dashboard') }}" class="rounded-full bg-[#14231d] px-4 py-2 text-sm font-medium text-[#f6f1e7] transition hover:bg-[#1f352b] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d] focus-visible:ring-offset-2 focus-visible:ring-offset-[#f6f1e7]">
                        Dashboard
                    </a>
                @else
                    <a href="{{ route('login') }}" class="rounded-full px-3 py-2 text-sm font-medium text-[#14231d]/80 transition hover:text-[#14231d] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d]">
                        Masuk
                    </a>
                    <a href="{{ route('register') }}" class="rounded-full bg-[#14231d] px-4 py-2 text-sm font-medium text-[#f6f1e7] transition hover:bg-[#1f352b] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d] focus-visible:ring-offset-2 focus-visible:ring-offset-[#f6f1e7]">
                        Daftar
                    </a>
                @endauth
            </div>
        </div>
    </header>

    <main id="main">
        <section class="mx-auto grid max-w-6xl gap-12 px-4 pb-16 pt-12 sm:px-6 sm:pt-16 lg:grid-cols-[1.05fr_0.95fr] lg:items-center lg:gap-16 lg:pb-24 lg:pt-24">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full border border-[#14231d]/15 bg-white/50 px-3 py-1 text-xs font-medium uppercase tracking-[0.16em] text-[#14231d]/70">
                    Membership &amp; loyalty multi-usaha
                </p>

                <h1 class="mt-5 text-4xl font-semibold leading-[1.05] tracking-tight sm:text-5xl lg:text-6xl">
                    Satu akun.<br>
                    <span class="text-[#b45309]">Banyak membership.</span>
                </h1>

                <p class="mt-5 max-w-xl text-base leading-relaxed text-[#14231d]/70 sm:text-lg">
                    Kelola kartu member, stamp, reward, dan transaksi untuk setiap usaha secara terpisah.
                    Konsumen cukup punya satu akun untuk semua usaha yang diikutinya.
                </p>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-full bg-[#14231d] px-6 py-3 text-sm font-semibold text-[#f6f1e7] transition hover:bg-[#1f352b] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d] focus-visible:ring-offset-2 focus-visible:ring-offset-[#f6f1e7]">
                        Buat akun member
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-full border border-[#14231d]/25 px-6 py-3 text-sm font-semibold text-[#14231d] transition hover:border-[#14231d] hover:bg-white/60 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d] focus-visible:ring-offset-2 focus-visible:ring-offset-[#f6f1e7]">
                        Masuk ke dashboard
                    </a>
                </div>

                <p class="mt-4 text-xs leading-relaxed text-[#14231d]/55">
                    Stamp dan reward setiap usaha terpisah dan tidak dapat dipindahkan antar-usaha.
                </p>
            </div>

            <div class="relative">
                <div aria-hidden="true" class="absolute -inset-6 -z-10 rounded-[2.5rem] bg-[#f2b84b]/30 blur-2xl"></div>

                <div class="rounded-[1.75rem] border border-[#14231d]/10 bg-white p-5 shadow-[0_24px_60px_-30px_rgba(20,35,29,0.45)] sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-[#14231d]/50">Kartu member</p>
                            <p class="mt-1 text-lg font-semibold">Kopi Nusantara</p>
                        </div>
                        <span class="rounded-full bg-[#14231d]/5 px-2.5 py-1 text-[0.65rem] font-medium uppercase tracking-wide text-[#14231d]/60">Aktif</span>
                    </div>

                    <p class="mt-4 font-mono text-xs tracking-[0.14em] text-[#14231d]/60">MEM-000482</p>

                    <div class="mt-6">
                        <div class="flex items-center justify-between text-xs text-[#14231d]/60">
                            <span>6 dari 8 stamp</span>
                            <span>2 lagi untuk reward</span>
                        </div>
                        <div class="mt-2 flex flex-wrap gap-2" role="img" aria-label="6 dari 8 stamp terkumpul">
                            @foreach (range(1, 8) as $stamp)
                                <span aria-hidden="true" class="grid size-8 place-items-center rounded-full border {{ $stamp <= 6 ? 'border-[#b45309] bg-[#f2b84b] text-[#14231d]' : 'border-dashed border-[#14231d]/25 bg-transparent text-transparent' }} text-xs font-semibold">
                                    ★
                                </span>
                            @endforeach
                        </div>
                    </div>

                    <div class="mt-6 flex items-end justify-between gap-4 border-t border-[#14231d]/10 pt-4">
                        <div>
                            <p class="text-[0.65rem] uppercase tracking-wide text-[#14231d]/50">Reward berikutnya</p>
                            <p class="mt-1 text-sm font-medium">Gratis 1 kopi susu</p>
                        </div>
                        <div aria-hidden="true" class="grid size-14 grid-cols-3 gap-0.5 rounded-lg bg-[#14231d] p-1.5">
                            @foreach (range(1, 9) as $cell)
                                <span class="rounded-[2px] {{ in_array($cell, [1, 2, 3, 5, 6, 8], true) ? 'bg-[#f6f1e7]' : 'bg-transparent' }}"></span>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="mt-4 rounded-2xl border border-[#14231d]/10 bg-[#14231d] p-4 text-[#f6f1e7] sm:ml-12">
                    <div class="flex items-center justify-between gap-4">
                        <div>
                            <p class="text-[0.65rem] uppercase tracking-[0.16em] text-[#f6f1e7]/50">Membership lain</p>
                            <p class="mt-1 text-sm font-medium">Barber Studio</p>
                        </div>
                        <p class="text-right text-xs text-[#f6f1e7]/70">4 stamp<br><span class="text-[#f2b84b]">Reward tersedia</span></p>
                    </div>
                </div>
            </div>
        </section>

        <section id="cara-kerja" class="border-y border-[#14231d]/10 bg-white/45">
            <div class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
                <div class="max-w-2xl">
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#b45309]">Cara kerja</p>
                    <h2 class="mt-3 text-2xl font-semibold tracking-tight sm:text-3xl">Tiga langkah, tanpa aplikasi tambahan</h2>
                </div>

                <ol class="mt-10 grid gap-5 md:grid-cols-3">
                    <li class="rounded-2xl border border-[#14231d]/10 bg-[#f6f1e7] p-6">
                        <span class="inline-grid size-9 place-items-center rounded-full bg-[#14231d] text-sm font-semibold text-[#f2b84b]">1</span>
                        <h3 class="mt-4 text-base font-semibold">Bergabung ke usaha</h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#14231d]/65">Pindai QR atau buka tautan usaha, lalu masuk dengan akun MEMBERKU. Satu usaha, satu membership.</p>
                    </li>
                    <li class="rounded-2xl border border-[#14231d]/10 bg-[#f6f1e7] p-6">
                        <span class="inline-grid size-9 place-items-center rounded-full bg-[#14231d] text-sm font-semibold text-[#f2b84b]">2</span>
                        <h3 class="mt-4 text-base font-semibold">Kumpulkan stamp</h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#14231d]/65">Stamp dihitung di server berdasarkan transaksi, nominal, atau item sesuai aturan program usaha.</p>
                    </li>
                    <li class="rounded-2xl border border-[#14231d]/10 bg-[#f6f1e7] p-6">
                        <span class="inline-grid size-9 place-items-center rounded-full bg-[#14231d] text-sm font-semibold text-[#f2b84b]">3</span>
                        <h3 class="mt-4 text-base font-semibold">Tukar reward</h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#14231d]/65">Tukar lewat staff atau QR sekali pakai. Stamp, stok, dan status divalidasi ulang saat konfirmasi.</p>
                    </li>
                </ol>
            </div>
        </section>

        <section id="untuk-usaha" class="mx-auto max-w-6xl px-4 py-16 sm:px-6 lg:py-20">
            <div class="grid gap-10 lg:grid-cols-[0.9fr_1.1fr] lg:items-start">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#b45309]">Untuk usaha</p>
                    <h2 class="mt-3 text-2xl font-semibold tracking-tight sm:text-3xl">Satu platform, banyak jenis usaha</h2>
                    <p class="mt-3 max-w-md text-sm leading-relaxed text-[#14231d]/65">
                        Aturan stamp tidak dikunci per industri. Coffee shop, salon, laundry, restoran, retail, dan bengkel dapat mengatur programnya sendiri.
                    </p>
                </div>

                <ul class="flex flex-wrap gap-2" aria-label="Jenis usaha yang didukung">
                    @foreach (['Coffee shop', 'Barbershop', 'Salon', 'Laundry', 'Restoran', 'Retail', 'Bengkel', 'Usaha jasa'] as $businessType)
                        <li class="rounded-full border border-[#14231d]/15 bg-white/60 px-4 py-2 text-sm text-[#14231d]/80">{{ $businessType }}</li>
                    @endforeach
                </ul>
            </div>
        </section>

        <section id="keamanan" class="border-t border-[#14231d]/10 bg-[#14231d] text-[#f6f1e7]">
            <div class="mx-auto grid max-w-6xl gap-10 px-4 py-16 sm:px-6 lg:grid-cols-[1fr_1.1fr] lg:py-20">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-[#f2b84b]">Keamanan &amp; integritas</p>
                    <h2 class="mt-3 text-2xl font-semibold tracking-tight sm:text-3xl">Data tenant tidak bercampur</h2>
                    <p class="mt-3 max-w-md text-sm leading-relaxed text-[#f6f1e7]/65">
                        Isolasi data, ledger append-only, dan token QR sekali pakai dirancang sejak awal — bukan ditambahkan belakangan.
                    </p>
                </div>

                <ul class="grid gap-4 sm:grid-cols-2">
                    <li class="rounded-2xl border border-[#f6f1e7]/15 p-5">
                        <h3 class="text-sm font-semibold">Tenant terisolasi</h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#f6f1e7]/60">Setiap query operasional dibatasi konteks usaha yang tervalidasi dari keanggotaan staff.</p>
                    </li>
                    <li class="rounded-2xl border border-[#f6f1e7]/15 p-5">
                        <h3 class="text-sm font-semibold">Ledger append-only</h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#f6f1e7]/60">Mutasi stamp tidak diedit atau dihapus; koreksi dilakukan lewat reversal yang tercatat.</p>
                    </li>
                    <li class="rounded-2xl border border-[#f6f1e7]/15 p-5">
                        <h3 class="text-sm font-semibold">QR sekali pakai</h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#f6f1e7]/60">Token redemption disimpan sebagai hash, berumur pendek, dan terikat pada satu tenant.</p>
                    </li>
                    <li class="rounded-2xl border border-[#f6f1e7]/15 p-5">
                        <h3 class="text-sm font-semibold">Stamp tidak berpindah</h3>
                        <p class="mt-2 text-sm leading-relaxed text-[#f6f1e7]/60">Saldo dan riwayat setiap usaha terpisah; tidak ada transfer stamp antar-usaha.</p>
                    </li>
                </ul>
            </div>
        </section>
    </main>

    <footer class="bg-[#f6f1e7]">
        <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-8 text-sm text-[#14231d]/60 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p>&copy; {{ date('Y') }} MEMBERKU. Platform membership &amp; loyalty multi-usaha.</p>
            <nav aria-label="Navigasi footer" class="flex items-center gap-5">
                <a href="{{ route('login') }}" class="hover:text-[#14231d] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d]">Masuk</a>
                <a href="{{ route('register') }}" class="hover:text-[#14231d] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#14231d]">Daftar</a>
            </nav>
        </div>
    </footer>
</body>
</html>
