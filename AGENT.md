# AGENT.md — Panduan Agent Pengembangan MEMBERKU

Dokumen ini adalah instruksi kerja wajib untuk AI coding agent (Antigravity) dan developer.

## 1. Misi

Bangun MEMBERKU sebagai SaaS Membership & Loyalty Multi-Usaha menggunakan Laravel dan MySQL. Prioritas tertinggi: keamanan multi-tenant, integritas transaksi/stamp, konsistensi ledger, dan pengalaman mobile yang sederhana.

## 2. Sumber Kebenaran

Baca sebelum coding:
1. `PRD.md`
2. `DATABASE.md` dan/atau `database/schema.sql`
3. `ERD.md`
4. `ROADMAP.md`
5. Prompt phase yang sedang dikerjakan.

Jika ada konflik, jangan menebak. Catat konflik dan ajukan keputusan. Keputusan produk yang telah dikunci:
- Satu konsumen hanya satu membership per usaha.
- Satu konsumen dapat menjadi member di banyak usaha.
- Stamp rules fleksibel.
- Program mendukung mode reset dan deduct/cumulative.
- Redemption mendukung staff-assisted dan QR.
- Stamp expiry configurable.

## 3. Stack dan Standar

- Backend: Laravel stable release yang kompatibel dengan environment; jangan meng-upgrade major version tanpa persetujuan.
- PHP: versi yang didukung versi Laravel yang dipilih.
- Database: MySQL 8+, InnoDB, utf8mb4.
- UI: Blade + Livewire + Tailwind CSS (atau stack starter kit yang disepakati sebelum Phase 01).
- Auth: Laravel starter kit resmi yang kompatibel.
- Tests: PHPUnit atau Pest, pilih satu dan konsisten.
- Formatting: Laravel Pint.
- Queue/cache: database driver untuk local MVP; Redis dapat dipakai di production.
- Time storage: UTC; tampilkan sesuai timezone bisnis.
- Currency: ISO 4217, default IDR.

Jangan menambahkan dependency besar tanpa alasan dan dokumentasi. Pin versi dependency melalui lockfile.

## 4. Arsitektur

Gunakan modular monolith, bukan microservices.

Struktur domain yang disarankan:
- Identity
- Platform
- Business/Tenant
- Membership
- Loyalty
- Transactions
- Rewards/Redemptions
- Notifications
- Reporting
- Audit

Pisahkan controller tipis, Form Request untuk validasi, Policy/Gate untuk authorization, Action/Service untuk use case, Model untuk relasi dan scope, Job untuk proses asynchronous, Event/Listener untuk notifikasi.

Jangan menaruh business logic inti di Blade/Livewire component atau controller.

## 5. Aturan Multi-Tenant — KRITIS

1. Setiap request tenant harus mempunyai tenant context yang tervalidasi dari user session/route domain, bukan `business_id` bebas dari browser.
2. Semua query tenant-scoped wajib dibatasi tenant aktif.
3. Jangan mengandalkan hidden input untuk keamanan.
4. Setiap endpoint detail/update/delete wajib melakukan authorization melalui Policy.
5. Staff hanya boleh mengakses usaha yang terdaftar pada `business_users` dan status keanggotaannya aktif.
6. Super Admin memakai jalur khusus yang eksplisit dan tercatat.
7. Terapkan unique composite indexes untuk identitas tenant.
8. Tambahkan automated tests yang mencoba IDOR/cross-tenant access.
9. Jangan membuat global scope yang dapat dilewati tanpa desain yang jelas; dokumentasikan penggunaan `withoutGlobalScopes`.
10. Background jobs wajib membawa business ID dan memvalidasi ulang tenant.

Tidak boleh ada query operasional yang mencari membership/transaksi/reward hanya berdasarkan ID tanpa business context.

## 6. Aturan Stamp dan Ledger — KRITIS

- Server adalah sumber perhitungan stamp.
- Browser hanya mengirim data transaksi; jangan menerima jumlah stamp final dari client.
- Gunakan DB transaction dan `lockForUpdate()` pada wallet, stok reward, dan token redemption.
- Gunakan idempotency key dan unique constraint untuk mencegah duplikasi.
- Ledger bersifat append-only setelah posted.
- Koreksi melalui reversal/adjustment, tidak mengedit ledger lama.
- Setiap adjustment wajib menyimpan actor, reason, tenant, dan referensi.
- Wallet balance tidak boleh negatif.
- Simpan snapshot rule/program yang digunakan pada transaksi/ledger.
- Refund/void tidak menghapus transaksi/ledger; buat reversal atau exception clawback.
- Expiry job harus idempotent dan memproses lot/ledger yang eligible.
- Satu redemption hanya dapat diproses sekali.

## 7. Aturan Reward dan QR

- QR member hanya untuk identifikasi.
- QR redemption memakai token kriptografis acak, tidak berisi sequential database ID.
- Simpan hash token, bukan token mentah.
- Token harus one-time, terikat tenant dan redemption, mempunyai expiry singkat.
- Staff scanner harus authenticated dan mempunyai permission.
- Validasi ulang status member, program, reward, stok, saldo, dan expiry pada server.
- Gunakan row lock dan unique constraints.
- Jangan menganggap QR yang berhasil dipindai berarti reward sudah fulfilled; perlu tahap konfirmasi.

## 8. Database

- Gunakan migration Laravel sebagai sumber skema yang dieksekusi.
- `database/schema.sql` adalah referensi/artefak ekspor; migration tetap sumber implementasi.
- Semua tabel memakai InnoDB, utf8mb4.
- Gunakan FK, index, unique composite index, check constraints bila didukung.
- Hindari cascade delete untuk data finansial/loyalty; gunakan soft delete atau status.
- Simpan waktu UTC.
- Gunakan DECIMAL untuk nominal, bukan float.
- Gunakan signed integer untuk delta ledger.
- Jangan mengubah nama kolom/tabel yang sudah dipakai tanpa migration aman.

## 9. Security dan Privacy

- Jangan commit `.env`, credentials, API keys, private keys, token, atau dump data pribadi.
- Gunakan Laravel hashing, CSRF, validation, escaping, rate limiting.
- Jangan log password, raw QR token, session, OTP, atau data pribadi berlebihan.
- Jangan expose customer data lintas tenant.
- Gunakan least privilege untuk staff.
- Tambahkan audit log untuk aksi sensitif.
- Jangan mengirim data pribadi ke layanan eksternal tanpa persetujuan/konfigurasi.

## 10. Workflow Tiap Phase

Sebelum implementasi:
1. Baca semua dokumen sumber.
2. Periksa repository dan environment yang benar-benar ada.
3. Buat rencana file/migration/test.
4. Identifikasi risiko dan dependency.
5. Jangan menimpa pekerjaan existing tanpa inspeksi.

Saat implementasi:
1. Kerjakan hanya scope phase aktif.
2. Ikuti pola kode yang sudah ada.
3. Buat migration, model, policy, service/action, request, UI, dan tests sesuai kebutuhan.
4. Jalankan formatter, static analysis jika tersedia, dan test relevan.
5. Jangan membuat placeholder yang diklaim selesai.
6. Jangan mengarang hasil test.

Sebelum menyatakan selesai:
- Jalankan test suite relevan.
- Laporkan perintah dan hasil aktual.
- Laporkan file utama yang dibuat/diubah.
- Laporkan risiko, asumsi, dan pekerjaan tertunda.
- Update checklist phase.
- Jangan lanjut phase berikutnya tanpa instruksi user.

## 11. Kualitas UI/UX

- Mobile-first, responsive.
- Navigasi konsisten untuk Super Admin, Owner/Staff, dan Customer.
- Status memakai label teks, bukan warna saja.
- Sediakan loading, empty, error, success, validation state.
- Konfirmasi untuk aksi berisiko.
- Tampilkan preview stamp dan reward sebelum program diaktifkan.
- Jangan menampilkan stamp sebagai saldo global lintas usaha.
- Aksesibilitas: label, focus state, keyboard navigation, contrast.

## 12. Larangan

- Jangan membuat microservices untuk MVP.
- Jangan menaruh seluruh business logic di controller.
- Jangan mempercayai `business_id`, `stamp_amount`, `price`, `reward_cost`, atau status yang dikirim client tanpa validasi server.
- Jangan menghapus ledger/transaksi/redemption yang sudah posted.
- Jangan mengimplementasikan stamp transfer lintas usaha.
- Jangan membuat fitur di luar phase tanpa kebutuhan.
- Jangan mengubah keputusan produk tanpa persetujuan.

## 13. Format Laporan Agent

Setiap phase wajib menghasilkan:
1. Ringkasan implementasi.
2. Daftar file utama.
3. Migration dan tabel yang dibuat.
4. Endpoint/route dan UI yang tersedia.
5. Test yang dijalankan beserta hasil aktual.
6. Keputusan teknis/asumsi.
7. Risiko dan TODO.
8. Checklist acceptance criteria.
