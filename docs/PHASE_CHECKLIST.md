# Phase Checklist — MEMBERKU

Dokumen ini adalah checklist eksekusi per phase. Status hanya diubah setelah bukti (command/test) dijalankan.

---

## Phase 00 — Repository & Environment Audit

**Status:** Selesai  
**Tanggal:** 11 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Baca seluruh dokumen produk | `PRD.md`, `AGENT.md`, `docs/DATABASE.md`, `docs/ERD.md`, `docs/ROADMAP.md`, `docs/PROMPTS_OPENCODE.md` dibaca | [x] |
| 2 | Inspeksi workspace & isi repo | Dokumen + baseline `docs/database_schema.sql` (413 baris); tidak ada aplikasi Laravel | [x] |
| 3 | Periksa Git | Bukan repo → `git init -b main`; identitas commit tersedia | [x] |
| 4 | Periksa PHP & ekstensi | PHP 8.3.33; `pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `intl`, `gd`, `zip` tersedia | [x] |
| 5 | Periksa Composer/Node/npm | Composer 2.7.7; Node 24.18.0; npm 11.16.0 | [x] |
| 6 | Periksa MySQL | 8.4.3, listen `127.0.0.1:3306`, strict mode, `utf8mb4_0900_ai_ci` | [x] |
| 7 | Verifikasi kompatibilitas framework | Packagist: Laravel 12.77 / 13.46; starter kit butuh `^12.0` | [x] |
| 8 | Tentukan stack final | Laravel 12.77 + Livewire starter kit v1.0.1 + PHPUnit 11 | [x] |
| 9 | Buat `docs/ENVIRONMENT_REPORT.md` | File ada, berisi hasil aktual | [x] |
| 10 | Buat `docs/TECHNICAL_DECISIONS.md` | File ada, keputusan + risiko | [x] |
| 11 | Catat gap/blocker | Baseline schema ditemukan; gap: composite tenant FK, kategori usaha, invite staff, lot expiry, disk 10.4 GB, Flux Pro | [x] |
| 12 | Tidak ada kode fitur/migration domain | Hanya dokumen + `.gitignore` | [x] |
| 13 | Tidak ada secret di repo | Tidak ada `.env`; hanya placeholder di dokumen | [x] |

### Command yang dijalankan (ringkas)

```powershell
git init -b main
php -v
composer --version
node -v
npm -v
git --version
php -m
php --ini
mysql -u root -h 127.0.0.1 -e "SELECT VERSION(), @@sql_mode, @@character_set_server, @@collation_server;"
composer show -a laravel/framework
```

### Catatan

- Belum ada test aplikasi pada Phase 00 karena aplikasi Laravel belum dibuat.
- Belum ada commit; menunggu review `git status`.

---

## Status Roadmap

| Phase | Nama | Status |
|---|---|---|
| 00 | Repository & Environment Audit | **Selesai** |
| 01 | Project Foundation | **Selesai** |
| 02 | Identity, Authentication & Authorization | **Selesai** |
| 03 | Tenant & Super Admin | **Selesai** |
| 04 | Customer & Membership | **Selesai** |
| 05 | Loyalty Program & Stamp Rules | **Selesai** |
| 06 | Transactions & Stamp Engine | **Selesai** |
| 07 | Rewards & Redemption | **Selesai** |
| 08 | Customer Experience & Notifications | **Selesai** |
| 09 | Reports, Import/Export & Audit | **Selesai** |
| 10 | SaaS Subscription & Platform Operations | **Selesai** |
| 11 | Security Hardening & Production Launch | **Selesai** |

---

## Phase 01 — Project Foundation

**Status:** Selesai  
**Tanggal:** 11 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Install Laravel 12 + Livewire starter kit tanpa menimpa dokumen | Laravel 12.77.0; starter kit v1.0.1; `PRD.md`/`docs/` utuh | [x] |
| 2 | Database `memberku` + `memberku_test` dan user aplikasi | Kedua DB dibuat; login user `memberku` berhasil | [x] |
| 3 | `.env.example` aman, timezone UTC, locale `id` | Tanpa secret; `APP_TIMEZONE=UTC`, `APP_LOCALE=id` | [x] |
| 4 | Session DB UTC + kolasi | `tz=+00:00`, `utf8mb4_0900_ai_ci` | [x] |
| 5 | Landing page responsive | `resources/views/welcome.blade.php` versi MEMBERKU | [x] |
| 6 | Navigation placeholder | Landing header, CTA login/daftar, dashboard auth | [x] |
| 7 | Error pages 403/404/500 | `resources/views/errors/*` custom, tanpa aset eksternal | [x] |
| 8 | Health endpoint | `GET /up` → 200 (test) | [x] |
| 9 | Migration default sukses | 3 migration, 9 tabel di `memberku` | [x] |
| 10 | Pint | `vendor/bin/pint` fixed 6 file; `--test` passed | [x] |
| 11 | PHPUnit + smoke test | 35 passed, 87 assertions | [x] |
| 12 | Struktur folder domain | `app/Domain/{10 domain}` + `app/Domain/README.md` | [x] |
| 13 | README instalasi lokal | Setup, DB, migrate, build, test, run | [x] |
| 14 | CI dasar | `.github/workflows/ci.yml` | [x] |
| 15 | Pin dependency | `composer.lock`; Livewire `^3.8.3` | [x] |

### Command dan hasil aktual

```powershell
composer install          # Laravel 12.77.0, 105 paket
php artisan migrate       # 3 migration DONE, 9 tabel
php artisan test          # 35 passed (87 assertions)
vendor/bin/pint --test    # passed
npm run build             # built in 714 ms
composer audit            # No security vulnerability advisories found
```

### Catatan

- Livewire 4.4.12 sempat terpasang dan menyebabkan error layout pada halaman settings; dipin ke `^3.8.3` (terpasang 3.8.14) yang juga menutup CVE-2026-81887.
- Test berjalan di MySQL `memberku_test`, bukan SQLite.
- `.env` tidak di-commit; `.env.example` berisi placeholder.

---

## Phase 02 — Identity, Authentication & Authorization

**Status:** Selesai  
**Tanggal:** 11 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Registrasi/login/logout | Starter kit Volt dipertahankan; registrasi menambah phone, status `pending`, dan `customer_profiles` | [x] |
| 2 | Password reset + email verification | Flow starter kit aktif; `User` implements `MustVerifyEmail`; verifikasi mengubah status ke `active` | [x] |
| 3 | Tabel identity/tenant | `customer_profiles`, `businesses`, `business_users`, `activity_logs`; kolom `users.phone/status/platform_role` | [x] |
| 4 | Role platform `super_admin` | `users.platform_role` + middleware `super.admin` + command promosi | [x] |
| 5 | Role tenant per usaha | Enum `BusinessRole` pada `business_users`; unique `(business_id, user_id)` | [x] |
| 6 | Permission granular | Matrix `Permission` + `BusinessRole::permissions()`; dokumen `docs/ROLE_PERMISSION_MATRIX.md` | [x] |
| 7 | Customer profile | Dibuat otomatis saat registrasi via listener `Registered` | [x] |
| 8 | Business context resolver | `BusinessContextResolver` memvalidasi membership aktif + status usaha; session hanya hint | [x] |
| 9 | Middleware & policy tenant | `ResolveBusinessContext`, `EnsureSuperAdmin`, `EnsureAccountIsActive`, `BusinessPolicy`, `BusinessUserPolicy` | [x] |
| 10 | Rate limiting auth | Login 5/menit; registrasi 5/menit; reset 5/menit; resend verifikasi 3/menit | [x] |
| 11 | Audit event | `auth.login`, `auth.logout`, invite, role changed, deactivate, platform access, promosi super admin | [x] |
| 12 | Guest tidak akses dashboard | Test `DashboardTest` + redirect `/app` dan `/platform` | [x] |
| 13 | Tenant A tidak akses tenant B | `TenantIsolationTest`: 403 pada context, 404 pada resource IDOR | [x] |
| 14 | Staff tidak jalankan permission owner | `AuthorizationMatrixTest` + policy staff/manage | [x] |
| 15 | Customer tidak akses dashboard bisnis | `TenantIsolationTest` customer → 403 | [x] |
| 16 | IDOR resource tenant | Team detail: known ID tenant lain → 404; konteks tenant lain → 403 | [x] |
| 17 | Password reset & verification flow | `PasswordResetTest`, `EmailVerificationTest`, `RegistrationProfileTest` | [x] |
| 18 | Dokumentasi role matrix + README | `docs/ROLE_PERMISSION_MATRIX.md`; README route/role/command | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 5 migration Phase 02 DONE
php artisan test              # 78 passed (228 assertions)
php artisan route:list        # /app, /app/{business}, /app/{business}/team/{businessUser}, /platform
```

### Catatan

- Tidak ada role tenant global; role hanya berlaku pada `business_users` per usaha.
- Super admin tidak memakai `Gate::before` dan tidak otomatis memiliki akses tenant.
- UI invite/terima undangan, CRUD staff, dan onboarding tenant penuh tetap menjadi scope Phase 03; service + audit sudah tersedia.
- Test rate limit berjalan dengan cache array; production memakai cache database.

---

## Phase 03 — Tenant & Super Admin

**Status:** Selesai  
**Tanggal:** 11 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | CRUD usaha (slug, nama, kategori, deskripsi, logo, alamat, kontak, timezone, currency, status) | `BusinessService`, `business.register`, `business.settings`; slug unik global termasuk soft-delete | [x] |
| 2 | Kategori usaha terkelola | Tabel `business_categories`, seed 8 kategori, `BusinessCategoryService`, `/platform/categories` | [x] |
| 3 | Pengaturan usaha | Prefix/padding/format nomor member, `brand_color`, logo pada `businesses`; `BusinessService::updateSettings/updateLogo` | [x] |
| 4 | Status `pending`, `active`, `suspended`, `archived` | Enum `BusinessStatus`; perubahan hanya super admin via `changeStatus` + audit | [x] |
| 5 | Onboarding owner | Usaha baru `pending`, owner aktif otomatis, halaman `/onboarding/{business}` khusus owner | [x] |
| 6 | Undangan staff | `business_invitations` + token hash SHA-256, expiry 7 hari, notifikasi, accept/decline/cancel/resend | [x] |
| 7 | Terima/tolak undangan | `invitations.show`; token terikat email, sekali pakai, kedaluwarsa ditolak | [x] |
| 8 | Ubah role & nonaktifkan akses | `BusinessUserService::changeRole/deactivate/reactivate`; role owner dilindungi | [x] |
| 9 | Dashboard super admin | `/platform` dengan total akun/usaha, status, kategori, dan usaha terbaru | [x] |
| 10 | Dashboard owner | Profil usaha, status, link tim/pengaturan, ringkasan awal | [x] |
| 11 | Audit log tenant & staff | `business.*`, `business_user.*`, `business_category.*` pada `activity_logs` | [x] |
| 12 | Slug global unik | `uniqueSlug()` termasuk `withTrashed()`; test suffix `-2` | [x] |
| 13 | Semua route usaha memakai konteks tenant | `business.context` + `Route::model('business', Business::class)` untuk halaman Volt | [x] |
| 14 | Usaha suspended diblokir | `BusinessContextResolver` + `ResolveOnboardingContext`; test dashboard/settings/team 403 | [x] |
| 15 | Tidak menampilkan data tenant lain | Query tim/undangan scoped; test lintas tenant 403/404 | [x] |
| 16 | Validasi logo (tipe, ukuran, path) | Validasi image/MIME/max 2 MB; disk `public`; file lama dihapus; test fake storage | [x] |
| 17 | UI onboarding, pengaturan, tim, undangan, platform | Volt: `business.register`, `business.settings`, `business.team`, `invitations.show`, `platform.businesses`, `platform.categories` | [x] |
| 18 | Dokumentasi onboarding | `docs/ONBOARDING.md`; README, role matrix, ERD, DATABASE, TECHNICAL_DECISIONS diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 3 migration Phase 03 DONE
php artisan test              # 137 passed (435 assertions)
vendor/bin/pint --test        # passed
npm run build                 # built in 778 ms
```

### Catatan

- Status usaha hanya dapat diubah super admin; owner tidak memiliki jalur untuk mengubah status.
- Undangan menyimpan hash token saja. Token mentah hanya ada pada notifikasi dan tautan.
- Menonaktifkan staff membatalkan undangan tertunda untuk email tersebut.
- Super admin tidak otomatis mendapat akses operasional tenant.
- Fitur membership/loyalty/transaksi merupakan scope Phase 04 dan belum dimulai.

---

## Phase 04 — Customer & Membership

**Status:** Selesai  
**Tanggal:** 11 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Customer profile & pengelolaan data pribadi | `customer_profiles` di-update dari `settings.profile` (birth date, gender, alamat, consent) + audit `customer.profile_updated` | [x] |
| 2 | Join membership via link/QR usaha & pendaftaran staff | `membership.join` (self-join) + `joinByStaff` (akun existing) | [x] |
| 3 | Pencarian customer aman (HP/email/member number) | Pencarian scoped tenant di `membership.index` | [x] |
| 4 | Membership unique `(business_id, customer_id)` | Constraint unik + join idempotent | [x] |
| 5 | Nomor member otomatis unik per business | `businesses.member_number_sequence` + format tenant | [x] |
| 6 | Status `pending`, `active`, `suspended`, `expired`, `cancelled` | Enum `MembershipStatus` + transisi tervalidasi | [x] |
| 7 | Histori perubahan status | `membership_status_histories` append-only | [x] |
| 8 | Kartu member digital responsive + branding | `membership.card` dengan logo/warna/nomor/status | [x] |
| 9 | QR identitas opaque/random | `membership_cards` token 32-byte terenkripsi + hash lookup | [x] |
| 10 | Dashboard konsumen | `/dashboard` menampilkan semua membership + usaha staff | [x] |
| 11 | Existing membership ditampilkan, tidak duplikat | Join idempotent + halaman join menampilkan existing | [x] |
| 12 | Satu customer banyak tenant | Test `customer_can_join_multiple_businesses` | [x] |
| 13 | QR hanya lookup, bukan stamp/reward | `findByIdentityCode` lookup saja; kartu menegaskan hal ini | [x] |
| 14 | Data customer hanya terlihat tenant tempat ia member | Query scoped + `MembershipPolicy`; cross-tenant → 404 | [x] |
| 15 | Kedaluwarsa otomatis | Command `memberku:expire-memberships` + schedule harian | [x] |
| 16 | Dokumentasi membership | `docs/MEMBERSHIP.md`; README, ERD, DATABASE, role matrix, TECHNICAL_DECISIONS diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 4 migration Phase 04 DONE
php artisan test              # 166 passed (503 assertions)
vendor/bin/pint --test        # passed
npm run build                 # built (empty chunk warning only)
```

### Catatan

- `memberships.customer_id` merujuk ke `users` (akun global), bukan `customer_profiles`.
- Token QR identitas disimpan terenkripsi (agar kartu bisa dirender ulang) dengan hash SHA-256 untuk lookup; token mentah tidak pernah masuk audit.
- `joinByStaff` hanya mendaftarkan akun yang sudah terdaftar; tidak membuat akun baru.
- Status `cancelled` bersifat terminal; `expired` dapat diaktifkan kembali oleh staff berwenang.
- Fitur loyalty program, transaksi, reward, dan laporan belum dimulai (Phase 05+).

---

## Phase 05 — Loyalty Program & Stamp Rules

**Status:** Selesai
**Tanggal:** 14 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | CRUD program loyalitas per usaha | `LoyaltyProgramService`, `loyalty.index` / `loyalty.show`; route `business.loyalty.*` | [x] |
| 2 | Status `draft`, `active`, `paused`, `ended` + transisi | Enum `ProgramStatus`, `allowedTransitions()`, `changeStatus` | [x] |
| 3 | Periode aktif, timezone, mode kedaluwarsa stamp | Kolom `starts_at`, `ends_at`, `timezone`, `expiry_mode`, `expiry_days`, `expiry_at` + validasi | [x] |
| 4 | Mode akumulasi `reset_on_reward` / `deduct_cost` | Enum `AccumulationMode`; pilihan di UI dan validasi service | [x] |
| 5 | Aturan `per_transaction`, `amount_threshold`, `item_based` | Enum `RuleType`, `loyalty_stamp_rules`, editor aturan + validasi per tipe | [x] |
| 6 | Manual adjustment bukan tipe aturan | Didokumentasikan di `docs/LOYALTY.md`; operasi ledger + alasan wajib pada Phase 06 | [x] |
| 7 | Minimum nominal, cap, rounding, stacking, prioritas | Kolom program/aturan, enum `RoundingMode`/`StackingMode`, evaluator + validasi konflik | [x] |
| 8 | Masa berlaku aturan | `valid_from` / `valid_until`; aturan di luar rentang diabaikan evaluator | [x] |
| 9 | Versioning/snapshot agar transaksi lampau aman | `loyalty_program_versions` immutable; versi baru saat aktivasi/perubahan non-draft | [x] |
| 10 | Pratinjau program & kartu stamp | `loyalty.show` memanggil `StampRuleEvaluator` server-side; tidak menulis data | [x] |
| 11 | Validasi konflik program tumpang tindih | Service menolak stacking berbeda / prioritas program atau aturan duplikat | [x] |
| 12 | Perhitungan tidak di client | `StampRuleEvaluator` pure PHP + bcmath; UI hanya mengirim nominal/kode item | [x] |
| 13 | Test tiap tipe aturan, batas minimum, kelipatan & rounding, cap, stacking, aturan nonaktif/kedaluwarsa, isolasi tenant | `tests/Feature/Loyalty/StampRuleEvaluatorTest.php`, `LoyaltyProgramServiceTest.php`, `LoyaltyHttpTest.php` | [x] |
| 14 | Dokumentasi + contoh coffee shop, barbershop, laundry, restoran | `docs/LOYALTY.md`; README, DATABASE, ERD, role matrix, TECHNICAL_DECISIONS diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 3 migration Phase 05 DONE
php artisan test              # 213 passed (602 assertions)
vendor/bin/pint --test        # passed
npm run build                 # built (empty chunk warning only)
```

### Catatan

- Phase 05 berhenti pada konfigurasi + evaluator. Wallet, ledger, earn saat transaksi, expiry job, reward, dan redemption belum dibuat.
- Snapshot program/aturan disimpan sebagai JSON immutable; transaksi Phase 06 wajib menyalin snapshot tersebut.
- Expiry per lot untuk `deduct_cost` diputuskan memakai `stamp_lot_consumptions` pada Phase 06 (lihat `TECHNICAL_DECISIONS.md`).
- Program `ended` bersifat terminal dan tidak dapat diubah/dihapus; hanya `draft` yang boleh dihapus.
- `loyalty.view` untuk owner/manager/staff; `loyalty.manage` hanya owner/manager. Resource tenant lain menghasilkan 404.

---

## Phase 06 — Transactions & Stamp Engine

**Status:** Selesai
**Tanggal:** 14 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Transaksi manual staff untuk membership tenant | `TransactionService`, Volt `transactions.index/create/show` | [x] |
| 2 | Item transaksi dan perhitungan total server-side | `transaction_items.line_total` dihitung dari qty × harga; total divalidasi service | [x] |
| 3 | Status draf/completed/voided/refunded/partially_refunded | Enum `TransactionStatus` + transisi; hanya completed memberi stamp | [x] |
| 4 | Nomor transaksi unik per usaha | Counter `businesses.transaction_number_sequence` + `lockForUpdate`; `TRX-000001` | [x] |
| 5 | Idempotency create/complete/void/refund/adjustment | `idempotency_keys` unik `(business_id, scope, key)` + hash payload | [x] |
| 6 | Wallet per membership/program/cycle | `loyalty_wallets` + unique + `CHECK balance_stamps >= 0` | [x] |
| 7 | Ledger append-only | `stamp_ledgers` tanpa update/delete; guard model | [x] |
| 8 | Earn server-side per transaksi/nominal/item | `StampRuleEvaluator` dipanggil `TransactionService::complete` | [x] |
| 9 | Expiry per lot idempotent | `stamp_lot_consumptions`, command `memberku:expire-stamps`, schedule 00:15 | [x] |
| 10 | Void/refund reversal | Ledger `reversal`; partial refund proporsional kumulatif dengan `reversed_stamps` | [x] |
| 11 | Reversal tanpa saldo negatif | `ReversalRequiresReviewException` + audit `transaction.reversal_blocked`; tidak membuat utang | [x] |
| 12 | Adjustment manual | Ledger `adjustment`, izin `loyalty.manage`, alasan wajib, konsumsi lot FIFO | [x] |
| 13 | Reconciliation wallet-ledger | `memberku:reconcile-loyalty-wallets` + `--fix`, audit `loyalty.wallet_reconciled` | [x] |
| 14 | Riwayat transaksi/stamp staff & customer | `membership.show`, `membership.history`, dashboard saldo | [x] |
| 15 | Permission dan isolasi tenant | `TransactionPolicy`, `transaction.view/create/void`; cross-tenant 404 | [x] |
| 16 | Test service/HTTP/command | 30 test Phase 06; total suite 243 passed / 686 assertions | [x] |
| 17 | Dokumentasi | `docs/TRANSACTIONS.md`; README, DATABASE, ERD, role matrix, TECHNICAL_DECISIONS diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 7 migration Phase 06 DONE
php artisan test              # 243 passed (686 assertions)
vendor/bin/pint --test        # passed
npm run build                 # dijalankan setelah dokumentasi
```

### Catatan

- Reward/redemption/QR redemption tetap Phase 07.
- Konkurensi memakai row lock + unique constraint; simulasi proses paralel penuh dibatasi environment Windows pengembangan.
- Reconciliation tidak membuat ledger baru; hanya menyelaraskan ringkasan saldo.

---

## Phase 07 — Rewards & Redemption

**Status:** Selesai
**Tanggal:** 14 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | CRUD reward per program (nama, deskripsi, gambar, biaya stamp, stok, periode, limit, instruksi, status, mode) | `RewardService`, Volt `rewards.index` / `rewards.show`; route `business.rewards.*` | [x] |
| 2 | Status reward `draft`/`active`/`inactive`/`ended` + transisi | Enum `RewardStatus`; `ended` terminal; hanya `draft` boleh dihapus | [x] |
| 3 | Katalog customer dengan indikator kelayakan | `RedemptionService::eligibility` + Volt `membership.rewards` | [x] |
| 4 | Penukaran dibantu staff | `RedemptionService::staffRedeem` → `confirmed` langsung + ledger | [x] |
| 5 | QR redemption (request, hash, TTL 2 mnt, sekali pakai, terikat tenant/member/reward) | `request`/`confirmByToken`/`reissueToken`; `redemption_tokens` hash SHA-256 | [x] |
| 6 | Lock wallet/stok/token saat konfirmasi | `lockForUpdate` pada reward, membership, program, wallet, token | [x] |
| 7 | Mode `deduct_cost` vs `reset_on_reward` | `charge()`: `redeem` −cost atau `reset` −saldo; FIFO via `consumeLots` | [x] |
| 8 | Status redemption `pending/confirmed/fulfilled/cancelled/expired` | Enum `RedemptionStatus` + transisi `canBeFulfilled/canBeCancelled` | [x] |
| 9 | Pembatalan, reversal, audit | `cancel`: pending tak mengubah apa pun; confirmed → `reversal` + restore stok + hapus lot konsumsi; fulfilled ditolak | [x] |
| 10 | Limit per member + stok aman konkurensi | `remainingQuotaFor`, `CHECK (stock_quantity IS NULL OR redeemed_quantity <= stock_quantity)`, row lock | [x] |
| 11 | Nomor penukaran unik per usaha | `businesses.redemption_number_sequence` + `RDM-{6 digit}` | [x] |
| 12 | Idempotency semua aksi | `redemption.request/staff_redeem/confirm/fulfill/cancel` + ledger key `redeem:{id}`/`reset:{id}`/`redeem-cancel:{id}` | [x] |
| 13 | Expiry otomatis pending | `memberku:expire-redemptions` + schedule tiap menit | [x] |
| 14 | Token mentah tidak pernah dilog | Test `raw_token_never_appears_in_audit_metadata` | [x] |
| 15 | Isolasi tenant + permission | `LoyaltyRewardPolicy`, `RewardRedemptionPolicy`, `BusinessPolicy::{viewRewards,manageRewards,redeemRewards}`; cross-tenant 404 | [x] |
| 16 | Test service/HTTP/command | 42 test Phase 07; total suite 285 passed / 830 assertions | [x] |
| 17 | Dokumentasi | `docs/REWARDS.md`; README, DATABASE, ERD, role matrix, TECHNICAL_DECISIONS diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 5 migration Phase 07 DONE
php artisan test              # 285 passed (830 assertions)
vendor/bin/pint --test        # passed
npm run build                 # built (empty chunk warning only)
```

### Catatan

- Token QR disimpan sebagai hash SHA-256; token mentah hanya ditampilkan sekali ke customer dan tidak pernah masuk audit/database.
- Stok berkurang saat konfirmasi (bukan saat request); pending yang kedaluwarsa tidak membebani stok maupun stamp.
- Mode efektif = `reward.redemption_mode ?? program.accumulation_mode`; `reset_on_reward` memotong seluruh saldo siklus.
- Pembatalan `confirmed` mengembalikan stamp (ledger `reversal`), mengembalikan stok, dan menghapus tautan `stamp_lot_consumptions` dari ledger redeem/reset; `fulfilled` tidak dapat dibatalkan.
- Laporan/notifikasi/PWA tetap Phase 08+.

---

## Phase 08 — Customer Experience & Notifications

**Status:** Selesai
**Tanggal:** 14 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Tabel `notifications` + index `(user_id, read_at, created_at)` | Migration `..._000016`; `Notification` model + factory | [x] |
| 2 | Preferensi notifikasi JSON per akun | Migration `..._000017`; `NotificationPreferences` value object + cast `array` di `User` | [x] |
| 3 | Enum kategori notifikasi | `NotificationType` (7 kategori, label + `categories()`) | [x] |
| 4 | Service dispatch in-app + email | `NotificationService::dispatch()` menghormati preferensi; `CustomerNotification` (channel `mail`) | [x] |
| 5 | Hook transaksi selesai | `TransactionService::complete` → `transaction_completed` (hanya saat baru + `totalStamps > 0`) | [x] |
| 6 | Hook status membership | `MembershipService::changeStatus` + `expireDue` → `membership_status_changed` | [x] |
| 7 | Hook penukaran | `RedemptionService` → `redemption_confirmed/fulfilled/cancelled/expired` | [x] |
| 8 | Hook stamp kedaluwarsa | `StampExpiryService::expireLot` → `stamps_expired` | [x] |
| 9 | Halaman daftar notifikasi + filter + tandai baca | Volt `notifications.index`; route `/notifications` | [x] |
| 10 | Halaman pengaturan notifikasi (privasi) | Volt `settings.notifications`; route `/settings/notifications` | [x] |
| 11 | Badge unread di sidebar | `unreadNotificationsCount()` + item "Notifikasi" | [x] |
| 12 | Stamp progress & kedaluwarsa terdekat | `LoyaltyWallet::nextExpiry()` di `membership.history`; progress bar di `membership.rewards` | [x] |
| 13 | PWA manifest + theme-color | `public/manifest.webmanifest`, `public/icons/icon.svg`, `<link rel="manifest">` di `partials/head.blade.php` | [x] |
| 14 | Otorisasi hanya pemilik | `NotificationPolicy` + `Route::model('notification', ...)` + query scoped | [x] |
| 15 | Test | 31 test Phase 08; total suite 316 passed / 922 assertions | [x] |
| 16 | Dokumentasi | `docs/NOTIFICATIONS.md`, `docs/CUSTOMER_UX_CHECKLIST.md`; README, DATABASE, ERD, role matrix, TECHNICAL_DECISIONS diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 2 migration Phase 08 DONE
php artisan test              # 316 passed (922 assertions)
vendor/bin/pint --test        # passed
npm run build                 # built (empty chunk warning only)
```

### Catatan

- Dispatch notifikasi dipanggil sinkron (bukan `DB::afterCommit`) karena callback `afterCommit` tidak dieksekusi saat test memakai trait `DatabaseTransactions`; baris notifikasi ditulis atomik di dalam transaksi domain dan email memakai `MAIL_MAILER=array` saat test.
- Tidak ada saldo stamp global lintas usaha; nama usaha selalu tampil pada kartu, histori, dan body notifikasi.
- Service worker offline caching penuh, web push, preferensi per usaha, dan digest ditunda (Phase 09+/khusus).
- Laporan/import-export tetap Phase 09.

---

## Phase 09 — Reports, Import/Export & Audit

**Status:** Selesai
**Tanggal:** 14 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Dashboard owner & ringkasan metrik | `ReportingService::summary()`, `BusinessDashboardController`, `business/dashboard.blade.php` | [x] |
| 2 | Filter tanggal (timezone usaha), program, status, staff, reward | `ReportFilters` + konversi UTC per `businesses.timezone`, Volt `reports.index` | [x] |
| 3 | Member listing, pagination & segmen filter dasar | `ReportingService::memberSegmentQuery()`, Volt `membership.index` (`paginate(20)`) | [x] |
| 4 | Queued CSV export dengan tenant scoping & minimasi PII | `report_exports`, `ReportExportService`, `GenerateReportExportJob`, `ReportExportPolicy`, masking email/HP, proteksi formula CSV | [x] |
| 5 | Import member CSV (dry-run preview, validasi, duplikat, error report) | `MemberImportService::preview()/execute()`, Volt `membership.import` | [x] |
| 6 | Audit log viewer owner/manager & super admin | `AuditQueryService`, Volt `audit.index` (`/app/{business}/audit`), Volt `platform.audit` (`/platform/audit`) | [x] |
| 7 | Wallet-ledger reconciliation report | `WalletReconciliationService::inspectForBusiness()` di `reports.index` | [x] |
| 8 | Laporan reward & stok | `ReportingService::rewardAndStockReport()` | [x] |
| 9 | Test Phase 09 & full suite | 7 test Phase 09 (58 assertions); total suite 323 passed / 980 assertions | [x] |
| 10 | Dokumentasi | `docs/REPORTING.md`, `docs/ROLE_PERMISSION_MATRIX.md`, `docs/PHASE_CHECKLIST.md` diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 1 migration Phase 09 (report_exports) DONE
php artisan test              # 323 passed (980 assertions)
php vendor/bin/pint --test    # passed
npm run build                 # built in 1.82s
```

### Catatan

- Export menggunakan CSV ber-BOM UTF-8 agar kompatibel dengan Excel tanpa menambah dependency berat (`phpspreadsheet`), diproses via queue job (`GenerateReportExportJob`) dengan `chunkById(500)`.
- Import member CSV bersifat idempoten dan hanya mendaftarkan akun user yang sudah terdaftar (mencegah pembuatan akun global tanpa verifikasi).
- SaaS subscription & platform billing tetap Phase 10.

---

## Phase 10 — SaaS Subscription & Platform Operations

**Status:** Selesai
**Tanggal:** 15 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Paket SaaS + batas fitur/kuota | Tabel `subscription_plans`, `SubscriptionPlanService`, `SubscriptionPlan` model, seed Starter/Growth/Scale, halaman `/platform/plans` | [x] |
| 2 | Status langganan `trial`, `active`, `past_due`, `suspended`, `cancelled`, `expired` | Enum `SubscriptionStatus` + state machine `canTransitionTo()`, `business_subscriptions`, `SubscriptionService::changeStatus` | [x] |
| 3 | Kuota staff, member, program, volume transaksi | `SubscriptionUsageService`; staff/member/program dihitung live, transaksi via `subscription_usage_counters` | [x] |
| 4 | Enforcement kuota di service | `BusinessInvitationService`, `BusinessUserService::reactivate`, `MembershipService::join`, `LoyaltyProgramService::create`, `TransactionService::performCompletion` | [x] |
| 5 | Middleware entitlement/fitur | `EnsureBusinessSubscription` (`subscription.active`) + `EnsurePlanFeature` (`plan.feature:*`); billing tetap terbuka | [x] |
| 6 | Super Admin mengelola paket & langganan | Volt `platform.plans`, `platform.subscriptions`, `platform.subscription`; ubah paket/status, renew, cancel scheduling, timeline | [x] |
| 7 | Billing provider hanya setelah disetujui | Provider-agnostic; kolom referensi nullable; tidak ada API key/webhook/penagihan nyata | [x] |
| 8 | Platform email / notifikasi status | `NotificationType::SubscriptionStatusChanged` + dispatch ke owner aktif saat status berubah | [x] |
| 9 | Monitoring queue | `RecordQueueHeartbeat` job + ringkasan pending/reserved/failed/oldest pada `/platform/operations` | [x] |
| 10 | Monitoring scheduler | Command `memberku:heartbeat` tiap menit + `platform_heartbeats` + status healthy/stale/missing | [x] |
| 11 | Backup/restore runbook + retensi | `docs/BACKUP_RESTORE.md`; konfigurasi `PLATFORM_BACKUP_RETENTION_DAYS`, `PLATFORM_DATA_RETENTION_DAYS` | [x] |
| 12 | Workflow penangguhan tenant | `processDue()` trial→expired, active→past_due→suspended, cancel-at-period-end→cancelled; banner + halaman billing | [x] |
| 13 | Dashboard pemakaian platform | `/platform/usage` dengan filter risiko kuota dan snapshot seluruh tenant | [x] |
| 14 | Dokumentasi deploy staging | `docs/STAGING_DEPLOYMENT.md`; scheduler cron, queue worker, smoke test, rollback | [x] |
| 15 | Test entitlement, kuota, transisi, tenant suspended | 22 test Phase 10: `SubscriptionLifecycleTest`, `SubscriptionEntitlementTest`, `SubscriptionQuotaTest`, `PlatformSubscriptionManagementTest` | [x] |
| 16 | Dokumentasi & README | `docs/PLATFORM_OPERATIONS.md`, DATABASE, ERD, README, PHASE_CHECKLIST diperbarui | [x] |

### Command dan hasil aktual

```powershell
php artisan migrate --force   # 5 migration Phase 10 DONE
php artisan test              # 345 passed (1063 assertions)
vendor/bin/pint --test        # passed
npm run build                 # built in 1.50s
```

### Catatan

- Langganan baru otomatis dibuat sebagai `trial` pada paket default melalui observer `Business`; tenant lama di-backfill `active` oleh migration.
- Paket default wajib aktif dan memuat semua fitur agar tenant existing tidak kehilangan akses setelah upgrade.
- Kuota diperiksa di dalam DB transaction dengan row lock; konsumsi volume transaksi hanya terjadi pada transisi nyata `draft` → `completed`.
- Status langganan terpisah dari status usaha. `suspended` langganan memblokir route operasional, tetapi halaman billing tetap dapat dibuka owner.
- Billing masih manual. Provider pembayaran, invoice otomatis, webhook signature/idempotency, dan pajak/prorasi belum diimplementasikan karena provider belum dipilih.
- Backup/restore adalah prosedur operasional, bukan fitur in-app. Queue worker perlu dijalankan agar heartbeat queue terdeteksi.
- Phase 11 (Security Hardening & Production Launch) belum dimulai.

---

## Phase 11 — Security Hardening & Production Launch

**Status:** Selesai (siap rilis staging/produksi; deploy produksi menunggu persetujuan operator)
**Tanggal:** 15 Desember 2026

| # | Item | Bukti | Status |
|---|---|---|---|
| 1 | Review routes, middleware, policies, cross-tenant IDOR, session & upload | `docs/SECURITY_AUDIT_REPORT.md`; `SecurityHeaders`, `RateLimitGuard`, `config/security.php`, `config/session.php` | [x] |
| 2 | Dependency vulnerability audit | `composer audit` (0 advisories), `npm audit --omit=dev` (0 vulnerabilities) | [x] |
| 3 | Static analysis & CI pipeline | `php vendor/bin/phpstan analyse` (level 5, 0 errors); ditambahkan ke `.github/workflows/ci.yml` | [x] |
| 4 | Privacy Policy & Terms of Service | `GET /privacy` (`legal.privacy`), `GET /terms` (`legal.terms`) | [x] |
| 5 | Alerting kesehatan platform | `memberku:check-platform-health` dijadwalkan tiap 5 menit (`routes/console.php`), log `platform.health.alert` | [x] |
| 6 | Load & concurrency smoke test | `tests/Feature/Production/LoadAndConcurrencySmokeTest.php` (batch 30 transaksi, 60 stamp, 10 redemption, 0 mismatch) | [x] |
| 7 | Production runbook, rollback, incident response & UAT checklist | `docs/PRODUCTION_RUNBOOK.md`, `docs/UAT_CHECKLIST.md`, `docs/BACKUP_RESTORE.md` | [x] |
| 8 | Security hardening & full automated tests | 9 test `tests/Feature/Production/*`; total suite **354 passed (1102 assertions)** | [x] |

### Command dan hasil aktual

```powershell
composer audit --no-interaction               # No security vulnerability advisories found
npm audit --omit=dev                          # found 0 vulnerabilities
php vendor/bin/phpstan analyse --no-progress  # [OK] No errors
php vendor/bin/pint --test                    # passed
npm run build                                 # built in 1.29s
php artisan test                              # 354 passed (1102 assertions)
```

### Catatan

- Deploy ke server produksi dan backup/restore drill pada infrastruktur target tetap memerlukan eksekusi & sign-off operator sesuai [docs/PRODUCTION_RUNBOOK.md](PRODUCTION_RUNBOOK.md) dan [docs/UAT_CHECKLIST.md](UAT_CHECKLIST.md).
