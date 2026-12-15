<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    @include('partials.head')
    <title>Syarat &amp; Ketentuan — MEMBERKU</title>
</head>
<body class="min-h-screen bg-white text-neutral-800 antialiased dark:bg-zinc-900 dark:text-neutral-200">
    <main class="mx-auto max-w-3xl px-6 py-12">
        <a href="{{ route('home') }}" class="text-sm font-medium text-neutral-500 hover:text-neutral-900 dark:text-neutral-400 dark:hover:text-white">&larr; Kembali ke Beranda</a>
        <h1 class="mt-4 text-3xl font-bold tracking-tight">Syarat &amp; Ketentuan — MEMBERKU</h1>
        <p class="mt-2 text-sm text-neutral-500 dark:text-neutral-400">Terakhir diperbarui: 15 Desember 2026</p>

        <div class="mt-8 space-y-6 text-sm leading-relaxed">
            <section>
                <h2 class="text-base font-semibold">1. Ruang Lingkup Layanan</h2>
                <p class="mt-2">MEMBERKU adalah platform SaaS membership dan program loyalitas berbasis stamp untuk berbagai usaha. Setiap usaha mengelola program, aturan stamp, transaksi, dan reward secara mandiri.</p>
            </section>
            <section>
                <h2 class="text-base font-semibold">2. Aturan Keanggotaan &amp; Stamp</h2>
                <p class="mt-2">Satu konsumen hanya memiliki satu membership per usaha, namun dapat bergabung di banyak usaha. Stamp tidak memiliki nilai tunai dan tidak dapat dipindahkan antar-usaha.</p>
            </section>
            <section>
                <h2 class="text-base font-semibold">3. Integritas Transaksi &amp; Penukaran</h2>
                <p class="mt-2">Perhitungan stamp dilakukan oleh server sesuai aturan program yang berlaku saat transaksi selesai. Penukaran reward tunduk pada ketersediaan stok, batas per member, dan validitas token QR.</p>
            </section>
            <section>
                <h2 class="text-base font-semibold">4. Langganan Usaha</h2>
                <p class="mt-2">Akses operasional tenant mengikuti status langganan usaha yang aktif. Usaha yang ditangguhkan tetap dapat mengakses halaman penagihan untuk pemulihan layanan.</p>
            </section>
        </div>
    </main>
</body>
</html>
