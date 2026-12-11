# PRD — MEMBERKU
## Membership & Loyalty Multi-Usaha Platform

**Versi:** 1.0  
**Status:** Baseline produk untuk implementasi  
**Tanggal:** 30 November 2026  
**Stack target:** Laravel + MySQL 8 + Blade/Livewire + Tailwind CSS

---

## 1. Ringkasan Produk

MEMBERKU adalah platform SaaS multi-tenant untuk membantu berbagai jenis usaha mengelola keanggotaan konsumen dan program loyalitas berbasis stamp. Satu konsumen memiliki satu akun global, tetapi memiliki **satu membership tersendiri pada setiap usaha** yang diikutinya. Setiap usaha mengelola program, aturan stamp, reward, transaksi, dan staff secara mandiri.

Contoh: Budi memiliki akun MEMBERKU dan menjadi member di Kopi Nusantara, Barber Studio, dan Laundry Bersih. Setiap usaha mempunyai nomor member, saldo stamp, kartu, riwayat, serta reward yang terpisah. Stamp dan reward tidak dapat dipindahkan antar-usaha.

Produk harus generik dan dapat dikonfigurasi untuk coffee shop, restoran, salon, barbershop, laundry, retail, bengkel, dan usaha jasa lainnya tanpa membuat cabang kode khusus per industri.

### 1.1 Keputusan produk yang sudah ditetapkan

| Area | Keputusan |
|---|---|
| Identitas member | Satu konsumen = satu membership per usaha |
| Multi-usaha | Satu akun konsumen dapat memiliki membership di banyak usaha |
| Aturan stamp | Flexible; dapat dipilih/dikonfigurasi usaha |
| Akumulasi stamp | Mendukung reset dan akumulasi/deduct; dapat dipilih per program |
| Penukaran reward | Mendukung verifikasi staff dan QR |
| Kedaluwarsa stamp | Dapat diatur per program |
| Platform konsumen | Web responsive/PWA sebagai baseline |
| Model bisnis | SaaS multi-tenant; billing dapat dikembangkan pada fase lanjutan |

### 1.2 Tujuan

1. Memudahkan usaha mendaftarkan dan mengelola member.
2. Memudahkan konsumen memantau status membership dan stamp dari satu akun.
3. Memberikan sistem stamp yang fleksibel berdasarkan transaksi, nominal, produk/layanan, atau bonus manual.
4. Menyediakan reward yang dapat dikonfigurasi dan ditukarkan dengan aman.
5. Menjaga isolasi data antar-usaha.
6. Menyediakan fondasi SaaS yang dapat dikembangkan dan dimonetisasi.

### 1.3 Bukan tujuan MVP

- Aplikasi native iOS/Android.
- Payment gateway dan settlement otomatis.
- POS penuh/inventory/accounting.
- Transfer stamp antar-usaha.
- Marketplace reward lintas usaha.
- Poin berbasis nilai uang sebagai pengganti stamp.
- Integrasi WhatsApp berbayar sebelum provider dipilih.

---

## 2. Persona dan Role

### 2.1 Super Admin Platform
Mengelola platform, tenant/usaha, status tenant, kategori usaha, paket SaaS, pengawasan operasional, dan audit lintas tenant yang sah.

### 2.2 Owner Usaha
Mengelola profil usaha, staff, membership, program stamp, aturan, reward, transaksi, redemption, laporan, dan pengaturan usaha.

### 2.3 Manager/Staff Usaha
Melakukan pencarian/registrasi member, pencatatan transaksi, pemberian stamp sesuai aturan, scan/verifikasi member, dan penukaran reward sesuai permission.

### 2.4 Konsumen/Member
Membuat akun, bergabung menjadi member usaha, melihat kartu dan status membership, saldo/riwayat stamp, reward, riwayat transaksi yang diizinkan, dan mengajukan/menyelesaikan redemption melalui QR.

### 2.5 Prinsip akun
- `users` adalah identitas login global.
- Profil konsumen disimpan terpisah di `customer_profiles`.
- `business_users` menghubungkan akun ke tenant dan role.
- Satu akun dapat menjadi staff di beberapa usaha jika diundang.
- Konsumen dapat memiliki satu membership per usaha: unique `(business_id, customer_id)`.
- Membership yang diblokir/berakhir tetap tersimpan untuk audit; tidak dibuat duplikat untuk menghindari histori terputus.

---

## 3. Ruang Lingkup Fitur

### 3.1 Public dan Authentication
- Landing page platform.
- Registrasi/login konsumen.
- Registrasi usaha dan pembuatan owner.
- Verifikasi email; verifikasi nomor HP dapat ditambahkan.
- Lupa/reset password.
- Logout semua sesi.
- Persetujuan syarat dan kebijakan privasi.
- Rate limit login, registrasi, OTP, dan endpoint QR.

### 3.2 Super Admin
- Dashboard: jumlah usaha, konsumen, membership, transaksi, stamp, redemption.
- CRUD usaha dan kategori usaha.
- Aktivasi, suspend, dan arsip usaha.
- Kelola akun dan status pengguna.
- Lihat ringkasan aktivitas tenant tanpa membuka data pribadi yang tidak diperlukan.
- Kelola paket dan langganan pada fase SaaS billing.
- Audit log platform.
- Pengaturan global: nama aplikasi, logo, email support, kebijakan.

### 3.3 Onboarding dan profil usaha
- Buat/edit profil usaha: nama, slug, kategori, deskripsi, logo, alamat, kontak, zona waktu, mata uang.
- Status usaha: pending, active, suspended, archived.
- Pengaturan nomor member, prefix, panjang nomor, dan format tampilan.
- Undang staff, tetapkan role/permission, nonaktifkan akses.
- Pengaturan branding kartu member.
- Pengaturan jam operasional hanya bila diperlukan; bukan prasyarat stamp.

### 3.4 Membership
- Registrasi konsumen mandiri untuk suatu usaha melalui link/QR undangan.
- Pendaftaran oleh staff/owner.
- Cari konsumen berdasarkan nomor HP/email/nomor member.
- Jika konsumen belum memiliki akun, proses pembuatan akun harus mengikuti verifikasi dan persetujuan.
- Satu membership per konsumen per usaha.
- Status: pending, active, suspended, expired, cancelled.
- Tanggal bergabung, tanggal berakhir opsional, status, nomor member.
- Kartu member digital dan QR identitas.
- Riwayat perubahan status.
- Import/export CSV/XLSX pada fase laporan.
- Persetujuan pemrosesan data dan preferensi komunikasi.

### 3.5 Loyalty Program dan Stamp
Setiap usaha dapat memiliki satu atau beberapa program. Untuk MVP, program aktif yang memberi stamp pada membership yang sama harus mempunyai aturan prioritas yang eksplisit agar transaksi tidak memberi stamp ganda tanpa disengaja.

Pengaturan program:
- Nama, deskripsi, periode aktif, status.
- Program berlaku untuk semua member atau segmen/ketentuan tertentu (segmen lanjutan).
- Mode akumulasi:
  - `reset_on_reward`: ketika reward tertentu ditukarkan, siklus stamp terkait di-reset sesuai konfigurasi.
  - `deduct_cost`: stamp dikurangi sebesar biaya reward; sisa stamp tetap ada.
  - Pengusaha dapat memilih mode pada program atau reward; jika `both`, UI menyediakan pilihan konfigurasi yang jelas dan tidak menggabungkan kedua perilaku secara ambigu.
- Masa berlaku stamp: tidak kedaluwarsa atau sejumlah hari/bulan; konfigurasi expiry dihitung dari tanggal earned per lot/ledger.
- Zona waktu mengikuti usaha.

Aturan pemberian stamp (flexible):
1. Per transaksi yang memenuhi syarat: N stamp per transaksi.
2. Berdasarkan nominal: setiap kelipatan nominal tertentu mendapat N stamp.
3. Berdasarkan produk/layanan: item tertentu mendapat N stamp.
4. Bonus manual: owner/staff berizin dapat menambah/mengurangi dengan alasan wajib.
5. Kombinasi aturan hanya jika prioritas dan stacking rule dikonfigurasi.
6. Minimal nominal, maksimum stamp per transaksi, pembulatan, transaksi refund, dan pengecualian harus dapat diatur.
7. Default MVP: satu rule utama per program; kombinasi multi-rule menjadi konfigurasi lanjutan dengan `stacking_mode` (`highest_only`, `sum`, `priority`).

### 3.6 Transaksi
- Buat transaksi untuk membership pada usaha yang sedang aktif.
- Nomor transaksi unik per usaha.
- Nominal subtotal, diskon, pajak opsional, total, mata uang, waktu, staff pencatat.
- Item transaksi opsional untuk rule berbasis produk/layanan.
- Status: draft, completed, voided, refunded, partially_refunded.
- Stamp hanya dihitung ketika transaksi `completed`.
- Transaksi yang di-void/refund membuat ledger reversal, bukan menghapus ledger lama.
- Idempotency key wajib untuk mencegah transaksi atau stamp ganda saat retry.
- Tidak perlu integrasi POS pada MVP; transaksi dapat dicatat dari dashboard.

### 3.7 Stamp Wallet dan Ledger
- Wallet terikat pada membership + program + cycle.
- Ledger bersifat append-only: earn, redeem, expire, adjustment, reversal.
- Saldo tidak boleh negatif.
- Setiap ledger menyimpan sumber, referensi transaksi/redemption, jumlah signed, saldo setelah transaksi (opsional), actor, alasan, timestamp, expiry.
- Saldo ringkasan boleh disimpan di wallet untuk performa, tetapi ledger adalah sumber audit.
- Semua perubahan saldo dilakukan dalam DB transaction dengan row lock.
- Tidak boleh mengedit atau menghapus ledger yang sudah diposting; koreksi memakai reversal/adjustment.

### 3.8 Reward dan Redemption
Reward memiliki:
- Nama, deskripsi, gambar opsional.
- Biaya stamp.
- Stok opsional (unlimited bila null).
- Periode aktif.
- Syarat minimum transaksi/produk opsional.
- Maksimum redemption per member/per periode opsional.
- Mode konsumsi stamp: reset atau deduct.
- Instruksi penggunaan.
- Status aktif/nonaktif.

Dua metode redemption:
1. **Staff-assisted:** member menunjukkan reward/kartu; staff memilih reward, sistem validasi dan konfirmasi.
2. **QR flow:** member meminta redemption, server membuat token acak sekali pakai dengan expiry singkat; staff memindai/ memasukkan token lalu mengonfirmasi. QR tidak boleh memuat ID database berurutan atau saldo stamp.
- Status redemption: pending, confirmed, fulfilled, cancelled, expired.
- Stok dan saldo dikunci saat konfirmasi.
- Redemption tidak dapat dipakai ulang.
- Pembatalan setelah stamp dipotong wajib membuat ledger reversal dan mengembalikan stok bila sesuai kebijakan.

### 3.9 Dashboard Konsumen
- Ringkasan akun.
- Daftar usaha tempat konsumen menjadi member.
- Detail membership per usaha.
- Kartu digital dan QR.
- Program aktif, progress stamp, stamp yang akan kedaluwarsa.
- Katalog reward dan kelayakan.
- Riwayat earn/redeem/expire/adjustment.
- Riwayat redemption dan QR redemption.
- Pengaturan profil, keamanan, privasi, dan logout.

### 3.10 Laporan Owner
- Total member, member aktif/nonaktif/expired.
- Member baru per periode.
- Transaksi dan total nominal.
- Stamp earned/redeemed/expired/adjusted.
- Reward paling banyak ditukar.
- Redemption pending/fulfilled.
- Export CSV/XLSX/PDF pada fase lanjutan.

### 3.11 Notifikasi
- Membership berhasil dibuat/diaktifkan.
- Stamp bertambah.
- Reward tersedia.
- Stamp akan kedaluwarsa.
- Redemption berhasil/gagal.
- Perubahan status membership.
- Kanal MVP: in-app notification dan email; WhatsApp fase integrasi.

---

## 4. User Journey Utama

### 4.1 Konsumen menjadi member
1. Konsumen membuka halaman/link/QR usaha.
2. Login atau registrasi.
3. Menyetujui syarat dan privasi.
4. Sistem mencari membership berdasarkan `(business_id, customer_id)`.
5. Jika belum ada, buat membership dan nomor member unik.
6. Jika sudah ada, tampilkan membership yang ada; jangan membuat duplikat.
7. Konsumen melihat kartu digital.

### 4.2 Staff mencatat transaksi dan stamp
1. Staff login dan memilih tenant aktif.
2. Staff mencari/scan member.
3. Server memvalidasi membership aktif dan program aktif.
4. Staff memasukkan nominal dan item.
5. Server menghitung stamp dari rule aktif; jangan percaya perhitungan dari browser.
6. Simpan transaksi, wallet, ledger, dan audit dalam satu DB transaction.
7. Tampilkan ringkasan transaksi dan stamp yang diberikan.
8. Konsumen menerima notifikasi.

### 4.3 Member menukar reward via staff
1. Member memilih reward atau staff memulai dari profil member.
2. Server memeriksa status membership, program, saldo, stok, limit, dan masa berlaku.
3. Staff mengonfirmasi penukaran.
4. Dalam DB transaction + row lock, buat redemption, potong/reset stamp, kurangi stok, tulis ledger.
5. Tampilkan status berhasil dan bukti redemption.

### 4.4 Member menukar reward via QR
1. Member meminta QR redemption.
2. Server membuat token acak sekali pakai dan expiry singkat (mis. 2 menit).
3. Member menampilkan QR.
4. Staff scan menggunakan akun tenant yang berwenang.
5. Server memvalidasi token, tenant, reward, expiry, status, dan idempotency.
6. Staff mengonfirmasi fulfillment.
7. Token ditandai consumed; redemption dan ledger diposting atomik.

---

## 5. Functional Requirements dan Acceptance Criteria

### FR-01 Multi-tenancy
- Semua data operasional tenant memiliki `business_id` atau relasi yang tervalidasi ke tenant.
- User tenant A tidak dapat membaca/mengubah data tenant B dengan mengganti URL/ID.
- Query tenant harus melalui tenant context/policy/scoped repository.
- Super Admin memakai jalur akses eksplisit dan tercatat.

**Acceptance:** automated feature test mencoba akses silang pada membership, transaksi, reward, ledger, redemption, staff, dan laporan; seluruhnya ditolak.

### FR-02 Unique membership
- Unique constraint `(business_id, customer_id)`.
- Pembuatan membership idempotent.
- Nomor member unique `(business_id, member_number)`.
- Membership cancelled/suspended tetap mempertahankan histori.

### FR-03 Stamp calculation
- Perhitungan hanya di server.
- Aturan dan versi aturan yang digunakan disimpan sebagai snapshot pada transaksi/ledger.
- Transaksi tidak boleh menghasilkan stamp dua kali.
- Transaksi refund menghasilkan reversal sesuai jumlah yang sebelumnya diberikan.
- Batas maksimum stamp diterapkan.

### FR-04 Ledger integrity
- Ledger immutable setelah posting.
- Saldo wallet tidak negatif.
- Mutasi wallet memakai row lock dan DB transaction.
- Setiap adjustment memerlukan reason dan actor.
- Ledger dapat direkonsiliasi dengan saldo wallet.

### FR-05 Reward integrity
- Stok tidak negatif.
- Redemption sekali pakai.
- QR token acak, hashed saat disimpan, memiliki expiry dan tenant binding.
- Double submit tidak menghasilkan double deduction.
- Cancel/refund redemption menghasilkan reversal yang dapat diaudit.

### FR-06 Expiry
- Expiry dapat diatur per program.
- Stamp yang kedaluwarsa dicatat sebagai ledger `expire`.
- Job expiry idempotent dan aman dijalankan berulang.
- Zona waktu dan batas tanggal konsisten.

### FR-07 Privacy dan security
- Password di-hash dengan algoritma Laravel.
- Authorization server-side pada setiap resource.
- Validasi input dan output escaping.
- Rate limiting pada auth dan QR.
- CSRF protection.
- Secrets hanya di environment.
- Data pribadi hanya ditampilkan sesuai role.
- Audit akses admin penting.
- Pengguna dapat meminta ekspor/penghapusan data sesuai kebijakan dan kewajiban retensi.

---

## 6. Business Rules

1. Satu akun konsumen dapat mempunyai banyak membership, tetapi maksimal satu per usaha.
2. Membership selalu terkait tepat satu usaha.
3. Nomor member hanya unik dalam usaha, bukan global.
4. Stamp, reward, transaksi, dan wallet tidak lintas tenant.
5. Stamp diberikan hanya untuk transaksi completed dan rule valid.
6. Bonus/manual adjustment memerlukan permission, alasan, dan audit.
7. Ledger tidak dihapus atau diedit setelah diposting.
8. Refund/void membalik stamp yang benar-benar diberikan; jika stamp sudah dibelanjakan, sistem membuat saldo negatif? **Tidak.** Sistem harus menahan reversal yang akan membuat saldo negatif dan membuat kasus exception untuk review owner, atau mengambil kebijakan clawback yang disetujui. Default MVP: reversal hanya sebesar saldo tersedia; sisa menjadi `pending_clawback`/exception untuk penyelesaian owner.
9. Mode `reset_on_reward` dan `deduct_cost` dipilih eksplisit; tidak dijalankan bersamaan untuk satu redemption.
10. QR member untuk identifikasi tidak sama dengan QR redemption sekali pakai.
11. Program yang tidak aktif tidak memberi stamp baru, tetapi histori dan redemption yang sah tetap dapat dilihat.
12. Saat rule/program berubah, transaksi lama tidak dihitung ulang otomatis.
13. Semua tanggal bisnis menggunakan timezone tenant; penyimpanan database menggunakan UTC.
14. Mata uang default IDR, tetapi skema mendukung ISO currency code.
15. Jika usaha suspended, operasi staff dihentikan; konsumen tetap dapat melihat histori sesuai kebijakan.

---

## 7. Non-Functional Requirements

- Laravel versi stabil yang kompatibel dengan PHP yang tersedia pada server saat implementasi; versi final dikunci dalam `composer.lock`.
- MySQL 8.0+ dengan InnoDB dan strict SQL mode.
- Responsive mobile-first.
- Target halaman dashboard umum p95 < 2.5 detik pada beban MVP yang disepakati.
- Semua daftar besar memakai pagination.
- Job berat menggunakan queue.
- Backup database harian dan uji restore berkala.
- Logging terstruktur tanpa password, token, atau data sensitif.
- Automated tests untuk domain kritis.
- WCAG-minded: label form, keyboard navigation, contrast, status tidak hanya dibedakan dengan warna.
- Bahasa awal Indonesia; struktur siap untuk lokalisasi.
- Observability: error tracking, queue monitoring, failed job review.

---

## 8. KPI Produk

- Jumlah usaha aktif.
- Jumlah member aktif per usaha.
- Persentase transaksi yang menghasilkan stamp.
- Redemption rate.
- Repeat purchase rate (jika data transaksi memadai).
- Jumlah stamp expired.
- Tingkat kegagalan transaksi/redemption.
- Jumlah insiden akses lintas tenant (target nol).

---

## 9. MVP dan Prioritas

### Must Have
Auth, tenant isolation, usaha, staff, customer profile, membership, digital card, program, stamp rules, transaksi manual, stamp ledger/wallet, reward, staff redemption, QR redemption, expiry, dashboard dasar, audit, automated tests.

### Should Have
Import/export, email notification, report filters, multi-program advanced rules, customer self-registration links, PWA install prompt.

### Could Have
WhatsApp, POS API, subscription billing, advanced segmentation, campaign, referral, analytics cohort.

### Won't Have in MVP
Native mobile apps, cross-business stamp wallet, marketplace, full POS/inventory.

---

## 10. Risiko dan Mitigasi

| Risiko | Mitigasi |
|---|---|
| Kebocoran data tenant | Tenant scope, policies, feature tests lintas tenant |
| Stamp ganda | Idempotency key, unique source reference, DB transaction |
| Saldo tidak cocok | Immutable ledger, reconciliation command |
| QR dipakai ulang | Random one-time token, hash, expiry, consumed_at |
| Refund setelah stamp dibelanjakan | Exception/clawback workflow, audit |
| Rule berubah di tengah program | Version/snapshot rule |
| Staff menyalahgunakan bonus | Permission, reason wajib, limit, audit |
| Program terlalu kompleks | MVP satu rule utama; advanced stacking setelah stabil |

---

## 11. Definition of Done

Fitur dianggap selesai jika:
- Acceptance criteria terpenuhi.
- Validasi dan authorization berjalan di server.
- Unit/feature tests lulus.
- Tenant isolation diuji.
- Migration dan rollback ditinjau.
- UI responsive dan state loading/empty/error tersedia.
- Audit log untuk aksi sensitif.
- Dokumentasi penggunaan dan teknis diperbarui.
- Tidak ada secret atau data produksi di repository.
