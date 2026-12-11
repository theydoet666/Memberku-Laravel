# Prompt OpenCode — MEMBERKU

## Cara menggunakan di OpenCode

1. Buka terminal pada root workspace/repository MEMBERKU, lalu jalankan `opencode`.
2. Pastikan file `PRD.md`, `AGENT.md`, `DATABASE.md`, `ERD.md`, `ROADMAP.md`, dan `database_schema.sql` tersedia di root repository.
3. Pilih agent/model coding yang memiliki akses baca/tulis workspace dan terminal. Berikan izin hanya untuk tindakan yang Anda pahami; jangan izinkan operasi destruktif tanpa review.
4. Kirim **Prompt Global** satu kali sebagai konteks kerja. Pastikan OpenCode membaca dokumen proyek, bukan mengasumsikan isinya.
5. Jalankan prompt Phase 00, review hasilnya, lalu lanjutkan phase satu per satu.
6. Setelah setiap phase, periksa `git diff`, jalankan test, dan commit perubahan yang sudah disetujui.
7. Jangan menjalankan semua phase sekaligus.

### Aturan operasional OpenCode
- Kerjakan pada workspace/repository aktif; jangan membuat project di lokasi lain tanpa instruksi.
- Gunakan terminal untuk memeriksa versi runtime, menjalankan Composer/Artisan/npm, migration, formatter, dan test.
- Sebelum perintah yang mengubah file, database, dependency, atau Git, jelaskan tujuan dan dampaknya. Minta persetujuan bila tindakan berisiko atau destruktif.
- Jangan menjalankan `migrate:fresh`, `db:wipe`, `schema:drop`, `git reset --hard`, `git clean -fd`, atau force push tanpa persetujuan eksplisit.
- Jangan menampilkan, membaca, menyalin, atau meng-commit secret dari `.env`; gunakan `.env.example` dengan placeholder.
- Bila tool/command tidak tersedia, laporkan dan berikan alternatif; jangan mengklaim sudah menjalankannya.
- Setelah implementasi, tampilkan ringkasan file berubah, hasil command aktual, dan sisa pekerjaan.

---

## Prompt Global (gunakan sebagai konteks awal)

```text
Anda bertindak sebagai Senior Laravel Architect, SaaS Multi-Tenant Engineer,
Database Designer, Security Engineer, dan QA Lead.

Bangun MEMBERKU, platform Membership & Loyalty Multi-Usaha.

WAJIB BACA:
- PRD.md
- AGENT.md
- DATABASE.md
- ERD.md
- ROADMAP.md

Keputusan produk yang tidak boleh diubah:
1. Satu konsumen hanya memiliki satu membership per usaha.
2. Satu konsumen dapat menjadi member di banyak usaha.
3. Setiap usaha mempunyai nomor member, program stamp, wallet, ledger, reward,
   transaksi, dan redemption yang terpisah.
4. Stamp rules fleksibel: per transaksi, nominal, item/layanan, dan bonus manual.
5. Program mendukung mode reset_on_reward dan deduct_cost. Owner dapat memilih
   mode; jangan jalankan kedua mode bersamaan dalam satu redemption.
6. Redemption mendukung staff-assisted dan QR one-time token.
7. Stamp expiry dapat diatur per program.
8. Stamp tidak dapat dipindahkan antar-usaha.

Gunakan modular monolith Laravel + MySQL 8, Blade/Livewire + Tailwind sesuai
stack yang disepakati pada Phase 00. Terapkan controller tipis, Form Request,
Policy, Action/Service, Job, Event/Listener, dan automated tests.

KEAMANAN KRITIS:
- Tenant context harus divalidasi dari session/route dan membership user.
- Jangan percaya business_id, stamp amount, price, reward cost, atau status dari client.
- Semua query tenant wajib scoped dan semua endpoint wajib authorization.
- Uji IDOR/cross-tenant access.
- Stamp ledger append-only; koreksi melalui reversal.
- Gunakan DB transaction, row lock, unique constraints, dan idempotency.
- QR redemption token random, disimpan hash, one-time, expiry singkat, tenant-bound.
- Jangan hapus histori transaksi, ledger, atau redemption.

CARA KERJA DI OPENCODE:
- Gunakan kemampuan baca/tulis file dan terminal yang tersedia pada sesi OpenCode.
- Mulai dengan membaca dokumen proyek dan memeriksa status Git serta isi workspace.
- Untuk pekerjaan besar, pecah menjadi rencana dan langkah kecil; implementasikan hanya phase yang diminta.
- Jangan mengarang output tool. Tampilkan command dan hasil aktual secara ringkas.
- Jangan mengubah konfigurasi agent/model OpenCode atau file konfigurasi global pengguna.

CARA KERJA:
- Kerjakan hanya phase yang diminta.
- Audit repository sebelum mengubah file.
- Buat rencana singkat sebelum coding.
- Jangan menimpa implementasi existing tanpa inspeksi.
- Jalankan formatter dan tests yang relevan.
- Jangan mengklaim test lulus jika belum dijalankan.
- Jangan lanjut ke phase berikutnya tanpa instruksi.
- Update dokumentasi dan checklist.
- Di akhir berikan file yang dibuat/diubah, migration, route/UI, perintah test
  beserta hasil aktual, asumsi, risiko, dan TODO.

Mulai hanya dari phase yang saya instruksikan.
```

---

## Phase 00 — Audit Repository & Environment

```text
Jalankan PHASE 00 — REPOSITORY & ENVIRONMENT AUDIT.

Baca AGENT.md dan semua dokumen produk terlebih dahulu.

Tugas:
1. Inspeksi repository dan status Git; jangan menghapus atau menimpa file.
2. Periksa versi PHP, Composer, Node, npm/pnpm, MySQL, ekstensi PHP, dan OS.
3. Jika repository kosong, rekomendasikan versi Laravel stabil yang kompatibel.
   Jika sudah ada project, identifikasi framework dan pola existing.
4. Evaluasi opsi UI starter kit: Laravel Livewire starter kit atau Blade/Livewire
   + Tailwind. Pilih opsi paling sederhana yang memenuhi PRD.
5. Identifikasi kebutuhan queue, scheduler, cache, mail, storage, dan deployment.
6. Buat TECHNICAL_DECISIONS.md berisi versi yang dipilih, alasan, dependency,
   struktur modular, strategi tenant isolation, strategi testing, dan risiko.
7. Buat ENVIRONMENT_REPORT.md berisi hasil pemeriksaan aktual.

Jangan implementasi modul bisnis, jangan membuat migration domain, dan jangan
mengklaim dependency tersedia tanpa memeriksa.

Exit criteria: laporan aktual, keputusan teknis, dan daftar blocker.
```

## Phase 01 — Project Foundation

```text
Jalankan PHASE 01 — PROJECT FOUNDATION sesuai ROADMAP.md.

Sebelum coding, audit hasil Phase 00 dan baca AGENT.md.

Implementasikan:
1. Buat Laravel project atau rapikan project existing tanpa menghapus pekerjaan valid.
2. Konfigurasi koneksi MySQL melalui environment.
3. Buat .env.example yang aman; jangan commit .env.
4. Set timezone penyimpanan UTC, locale default id, dan konfigurasi app URL.
5. Pasang starter UI yang dipilih pada Phase 00.
6. Siapkan layout dasar responsive, navigation placeholder, landing page,
   403/404/500 pages, dan health endpoint.
7. Setup Pint, PHPUnit/Pest sesuai keputusan, factory, seeder, dan test database.
8. Siapkan struktur folder domain modular tanpa membuat abstraksi berlebihan.
9. Tambahkan README instalasi lokal, setup database, migrate, seed, test, dan run.
10. Setup CI dasar jika repository dan platform mendukung.

Jangan membuat fitur membership/loyalty dulu.

Tests:
- app boots
- route health merespons
- migration default sukses
- test smoke lulus
- Pint lulus

Laporkan versi runtime aktual, command yang dijalankan, hasil test, dan blocker.
```

## Phase 02 — Identity, Authentication & Authorization

```text
Jalankan PHASE 02 — IDENTITY, AUTHENTICATION & AUTHORIZATION.

Implementasikan:
1. Registrasi/login/logout, password reset, email verification.
2. Tabel users, customer_profiles, business_users, roles/permissions sesuai desain.
3. Role platform: super_admin.
4. Role tenant: owner, manager, staff dengan permission granular.
5. Customer dapat memiliki customer profile.
6. Business context resolver yang memvalidasi user benar-benar terdaftar pada tenant.
7. Middleware dan Policies untuk resource tenant.
8. Rate limiting untuk auth.
9. Audit event untuk login penting, invite, perubahan role, dan akses admin.

Wajib:
- Jangan menggunakan role global tunggal untuk staff multi-usaha.
- Role tenant harus disimpan per business.
- Jangan percaya business_id dari request.
- Super admin access harus eksplisit.

Tests:
- guest tidak dapat mengakses dashboard
- user tenant A tidak dapat mengakses tenant B
- staff tidak dapat menjalankan permission owner
- customer tidak dapat mengakses dashboard bisnis
- password reset dan verification flow
- IDOR tests untuk resource tenant dummy

Buat ROLE_PERMISSION_MATRIX.md dan update README.
Jangan lanjut ke Phase 03.
```

## Phase 03 — Tenant & Super Admin

```text
Jalankan PHASE 03 — TENANT & SUPER ADMIN.

Implementasikan:
1. CRUD businesses dengan slug unik, nama, kategori, deskripsi, logo, alamat,
   kontak, timezone, currency, status.
2. Business settings: member number prefix/format, branding, preferensi.
3. Status tenant: pending, active, suspended, archived.
4. Owner onboarding dan relasi owner ke business.
5. Invite staff, terima/tolak undangan, ubah role, nonaktifkan akses.
6. Dashboard super admin: total usaha, status usaha, user, statistik ringkas.
7. Dashboard owner: profil usaha, staff, ringkasan awal.
8. Audit log untuk perubahan tenant dan staff.

Wajib:
- slug unik global.
- Semua route bisnis menggunakan tenant context.
- Tenant suspended tidak boleh melakukan operasi bisnis.
- Jangan tampilkan data tenant lain.
- Upload logo divalidasi tipe, ukuran, dan storage path.

Tests:
- CRUD tenant sesuai role
- cross-tenant isolation
- suspended tenant blocked
- staff invitation authorization
- upload validation

Tambahkan dokumentasi onboarding dan update checklist.
```

## Phase 04 — Customer & Membership

```text
Jalankan PHASE 04 — CUSTOMER & MEMBERSHIP.

Implementasikan:
1. customer profile dan pengelolaan data pribadi.
2. Join membership melalui link/QR usaha dan pendaftaran oleh staff.
3. Pencarian customer aman berdasarkan nomor HP/email/member number.
4. Membership dengan unique (business_id, customer_id).
5. Nomor member otomatis dan unique per business.
6. Status pending, active, suspended, expired, cancelled.
7. Histori perubahan status.
8. Kartu member digital responsive dengan branding usaha.
9. QR identitas member menggunakan token opaque/random; jangan gunakan ID berurutan.
10. Dashboard konsumen: daftar semua membership dan detail per usaha.

Wajib:
- Jika customer sudah memiliki membership di usaha yang sama, tampilkan membership existing.
- Satu customer dapat memiliki membership pada tenant berbeda.
- QR identitas hanya untuk lookup; tidak boleh langsung memberi stamp/reward.
- Data customer hanya terlihat pada tenant tempat ia menjadi member dan oleh role berizin.

Tests:
- unique membership per tenant
- same customer can join multiple tenants
- duplicate join idempotent
- member number unique per tenant
- membership status authorization
- QR lookup tenant-bound
- cross-tenant privacy

Sediakan UI empty/loading/error state dan update ERD jika implementasi berubah.
```

## Phase 05 — Loyalty Program & Stamp Rules

```text
Jalankan PHASE 05 — LOYALTY PROGRAM & STAMP RULES.

Implementasikan:
1. CRUD loyalty program per business.
2. Program status draft, active, paused, ended.
3. Periode aktif, timezone, expiry policy.
4. Mode akumulasi:
   - reset_on_reward
   - deduct_cost
   Owner dapat memilih mode yang didukung.
5. Stamp rules:
   - per_transaction: N stamp per transaksi valid
   - amount_threshold: setiap kelipatan nominal mendapat N stamp
   - item_based: produk/layanan tertentu mendapat N stamp
   - manual_adjustment: hanya actor dengan permission dan reason wajib
6. Pengaturan minimum transaksi, max stamp per transaksi, rounding,
   stacking mode, priority, dan rule active period.
7. Version/snapshot rule supaya perubahan tidak mengubah transaksi lampau.
8. Preview program dan kartu stamp.
9. Validasi konflik program aktif dan aturan stacking.

Jangan menghitung stamp dari client. Buat StampRuleEvaluator service yang unit-tested,
tetapi belum perlu menghubungkan semua transaksi jika Phase 06 belum dimulai.

Tests:
- setiap rule type
- batas minimum
- nominal kelipatan dan rounding
- max stamp cap
- stacking mode
- inactive/expired rule
- tenant isolation

Dokumentasikan contoh konfigurasi coffee shop, barbershop, laundry, restoran.
```

## Phase 06 — Transactions & Stamp Engine

```text
Jalankan PHASE 06 — TRANSACTIONS & STAMP ENGINE.

Implementasikan:
1. transaksi manual oleh staff untuk membership di tenant aktif.
2. transaction items untuk rule item-based.
3. status draft, completed, voided, refunded, partially_refunded.
4. nomor transaksi unik per business.
5. idempotency key untuk create/complete transaction.
6. loyalty wallets per membership + program + cycle.
7. append-only stamp_ledgers: earn, redeem, expire, adjustment, reversal.
8. kalkulasi stamp server-side menggunakan rule evaluator Phase 05.
9. DB transaction dan lockForUpdate pada wallet.
10. stamp expiry per earn lot/ledger dengan expires_at.
11. reversal untuk void/refund; jangan hapus ledger.
12. exception workflow bila reversal akan menyebabkan saldo negatif karena stamp
    sudah dipakai; jangan diam-diam membuat saldo negatif.
13. Riwayat transaksi dan stamp untuk konsumen.

Wajib:
- transaksi completed hanya memberi stamp satu kali.
- simpan rule snapshot.
- wallet balance harus konsisten dengan ledger.
- setiap ledger mempunyai business_id, wallet_id, actor/source reference.
- amount menggunakan DECIMAL, stamp menggunakan integer.
- semua proses idempotent.

Tests:
- earn per transaksi/nominal/item
- double submit tidak double earn
- concurrent completion
- void/refund reversal
- expiry job idempotent
- no negative balance
- ledger immutable behavior
- cross-tenant access

Tambahkan command reconciliation wallet-ledger.
```

## Phase 07 — Rewards & Redemption

```text
Jalankan PHASE 07 — REWARDS & REDEMPTION.

Implementasikan:
1. CRUD reward: nama, deskripsi, image, stamp cost, stok, periode, limit,
   instruksi, status, dan redemption mode.
2. Customer reward catalog dan eligibility indicator.
3. Staff-assisted redemption.
4. QR redemption:
   a. customer request redemption
   b. server membuat random token kuat
   c. simpan token hash saja
   d. token expiry singkat dan one-time
   e. token terikat business, membership, reward, redemption
   f. staff tenant terkait scan dan konfirmasi
5. Lock wallet, reward stock, dan token saat konfirmasi.
6. Deduct_cost mengurangi sejumlah stamp; reset_on_reward menjalankan reset
   sesuai aturan program/cycle yang dipilih.
7. Status pending, confirmed, fulfilled, cancelled, expired.
8. Pembatalan/reversal dan audit.
9. Limit per member dan stock concurrency safe.

Wajib:
- satu token tidak bisa dipakai dua kali.
- stok tidak negatif.
- wallet tidak negatif.
- satu redemption hanya memotong stamp sekali.
- staff hanya dapat scan untuk tenantnya.
- token raw tidak masuk log.

Tests:
- staff redemption
- QR create/scan/confirm
- expired/used token rejected
- duplicate confirm idempotent
- concurrent redemption
- stock depletion
- cancel/reversal
- reset vs deduct policy
- cross-tenant QR attack

Buat panduan operasional redemption.
```

## Phase 08 — Customer Experience & Notifications

```text
Jalankan PHASE 08 — CUSTOMER EXPERIENCE & NOTIFICATIONS.

Selesaikan UX konsumen mobile-first:
1. Dashboard daftar membership lintas usaha.
2. Detail membership dan kartu digital.
3. Stamp progress dan stamp expiry.
4. Reward catalog, detail, dan redemption request.
5. QR redemption customer dan status redemption.
6. Riwayat transaksi, stamp, reward.
7. Profile/security/privacy settings.
8. In-app notifications dan email notifications.
9. PWA manifest/install experience bila feasible.
10. Loading, empty, offline, validation, success, error states.

Wajib:
- Tidak ada saldo stamp global lintas usaha.
- Tampilkan konteks nama usaha pada setiap kartu dan histori.
- Jangan expose raw database ID atau token.
- Accessibility keyboard, labels, contrast, screen reader.
- Responsive mobile dan desktop.

Tests:
- customer hanya melihat datanya sendiri
- membership multi-business display
- notification authorization
- redemption flow end-to-end
- responsive smoke/manual QA checklist

Sertakan screenshot atau ringkasan halaman yang telah diverifikasi jika environment mendukung.
```

## Phase 09 — Reports, Import/Export & Audit

```text
Jalankan PHASE 09 — REPORTS, IMPORT/EXPORT & AUDIT.

Implementasikan:
1. Dashboard owner: member aktif, member baru, transaksi, stamp earned,
   redeemed, expired, adjustment, reward redemption.
2. Filter tanggal, program, status, staff, reward.
3. Member listing dan segment filter dasar.
4. CSV/XLSX export dengan tenant scoping dan permission.
5. Import member CSV dengan preview, validation, duplicate handling, error report.
6. Audit log viewer untuk owner dan super admin sesuai scope.
7. Wallet-ledger reconciliation report.
8. Redemption report dan stock report.
9. Pagination dan queued export untuk data besar.

Wajib:
- angka laporan dihitung dari sumber data konsisten.
- export tidak boleh mengandung data tenant lain.
- import memiliki dry-run/preview dan idempotent strategy.
- PII diminimalkan pada export.
- audit log tidak dapat diubah staff biasa.

Tests:
- report aggregation
- date/timezone boundaries
- export tenant isolation
- import duplicate/invalid rows
- audit permissions
- reconciliation mismatch detection
```

## Phase 10 — SaaS Subscription & Platform Operations

```text
Jalankan PHASE 10 — SAAS SUBSCRIPTION & PLATFORM OPERATIONS.

Implementasikan:
1. subscription plans dan feature limits.
2. business subscriptions: trial, active, past_due, suspended, cancelled, expired.
3. quota usage: staff, member, program, transaction volume sesuai paket.
4. middleware entitlement/feature gate.
5. Super Admin kelola paket dan subscription.
6. Billing provider hanya setelah provider dan skema pembayaran disetujui.
   Jangan mengarang API key atau mengaktifkan pembayaran nyata.
7. Email templates, queue monitoring, scheduler monitoring.
8. Backup/restore runbook, retention, tenant suspension workflow.
9. Platform usage dashboard.
10. Dokumentasi deployment staging.

Tests:
- plan entitlement
- quota enforcement
- subscription state transitions
- suspended tenant access
- billing webhook signature/idempotency jika provider telah dipilih
```

## Phase 11 — Security Hardening & Production Launch

```text
Jalankan PHASE 11 — SECURITY HARDENING & PRODUCTION LAUNCH.

Lakukan:
1. Review semua routes, middleware, policies, Form Requests.
2. Audit cross-tenant access untuk semua model operasional.
3. Audit XSS, CSRF, SQL injection, mass assignment, file upload.
4. Audit QR token, rate limit, replay, brute force, session security.
5. Audit stamp ledger, idempotency, concurrency, stock, refund, expiry.
6. Dependency vulnerability audit.
7. Static analysis dan full automated tests.
8. Load test skenario dashboard, transaksi, earn stamp, redemption.
9. Backup dan restore drill.
10. Queue, scheduler, logging, monitoring, alerting.
11. UAT dengan skenario coffee shop, salon/barbershop, laundry, restoran.
12. Buat deployment runbook, rollback plan, incident response, release checklist.
13. Jangan deploy ke production atau menjalankan migrasi destruktif tanpa approval eksplisit.

Exit:
- semua blocker keamanan ditutup
- tests lulus
- backup restore teruji
- UAT disetujui
- rollback tersedia
- production smoke test selesai
```

---

## Prompt Perbaikan / Bug Fix

```text
Perbaiki bug berikut pada MEMBERKU: [TEMPEL DESKRIPSI BUG].

Sebelum mengubah kode:
1. Reproduksi bug.
2. Temukan root cause; jangan hanya menutupi gejala.
3. Periksa dampak multi-tenant, authorization, ledger, dan idempotency.
4. Buat regression test yang gagal sebelum fix.
5. Implementasikan perbaikan terkecil yang aman.
6. Jalankan regression test dan test suite terkait.
7. Laporkan file yang berubah, root cause, command test, hasil aktual, dan risiko.

Jangan mengubah scope atau fitur lain.
```

## Prompt Code Review

```text
Lakukan code review untuk perubahan phase ini berdasarkan PRD.md dan AGENT.md.

Prioritaskan:
1. Cross-tenant data leakage / IDOR.
2. Missing authorization dan mass assignment.
3. Stamp double earn, double redeem, negative balance.
4. Race condition dan missing DB transaction/row lock.
5. QR replay dan token leakage.
6. Refund/reversal/expiry integrity.
7. Query N+1, index, pagination, dan performance.
8. Validation, privacy, logging, accessibility.

Jangan langsung mengubah kode. Berikan temuan berdasarkan severity
(Critical/High/Medium/Low), file dan lokasi, skenario eksploitasi/bug,
dampak, dan rekomendasi. Setelah review, tunggu persetujuan untuk perbaikan.
```
