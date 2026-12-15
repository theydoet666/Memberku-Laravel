<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
<head>
    @include('partials.head')
    <title>Kebijakan Privasi — MEMBERKU</title>
</head>
<body class="min-h-screen bg-white text-neutral-800 antialiased dark:bg-zinc-900 dark:text-neutral-200">
    <main class="mx-auto max-w-3xl px-6 py-12">
        <a href="{{ route('home') }}" class="text-sm font-medium text-neutral-500 hover:text-neutral-900 dark:text-neutral-400 dark:hover:text-white">&larr; Kembali ke Beranda</a>
        <h1 class="mt-4 text-3xl font-bold tracking-tight">Kebijakan Privasi — MEMBERKU</h1>
        <p class="mt-2 text-sm text-neutral-500 dark:text-neutral-400">Terakhir diperbarui: 15 Desember 2026</p>

        <div class="mt-8 space-y-6 text-sm leading-relaxed">
            <section>
                <h2 class="text-base font-semibold">1. Data yang Kami Kumpulkan</h2>
                <p class="mt-2">Kami mengumpulkan data akun (nama, email, nomor telepon, kata sandi terenkripsi) dan data profil member yang Anda berikan saat mendaftar atau bergabung pada suatu usaha.</p>
            </section>
            <section>
                <h2 class="text-base font-semibold">2. Isolasi Data Multi-Usaha</h2>
                <p class="mt-2">Data membership, saldo stamp, transaksi, dan penukaran reward dipisahkan secara ketat per usaha. Usaha lain tidak dapat mengakses data transaksi atau profil Anda di luar keanggotaan usaha tersebut.</p>
            </section>
            <section>
                <h2 class="text-base font-semibold">3. Keamanan &amp; Minimasi PII</h2>
                <p class="mt-2">Token QR penukaran disimpan sebagai hash satu arah dan memiliki masa berlaku singkat. Export laporan melakukan masking pada email dan nomor telepon customer.</p>
            </section>
            <section>
                <h2 class="text-base font-semibold">4. Retensi &amp; Penghapusan Data</h2>
                <p class="mt-2">Data transaksi dan ledger stamp disimpan untuk integritas audit usaha. Data tenant yang berhenti berlangganan dipertahankan selama {{ (int) config('platform.data_retention_days', 365) }} hari sebelum penghapusan permanen sesuai kebijakan retensi platform.</p>
            </section>
        </div>
    </main>
</body>
</html>
