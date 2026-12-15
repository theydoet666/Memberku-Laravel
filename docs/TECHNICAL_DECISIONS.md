# Technical Decisions â€” MEMBERKU

**Phase:** 00 â€” Repository & Environment Audit  
**Tanggal:** 11 Desember 2026  
**Status:** Disepakati untuk Phase 01  
**Referensi:** `PRD.md`, `AGENT.md`, `docs/DATABASE.md`, `docs/ERD.md`, `docs/ROADMAP.md`, `docs/ENVIRONMENT_REPORT.md`

---

## 1. Keputusan Stack

| Area | Keputusan | Alasan |
|---|---|---|
| Framework | **Laravel 12.77.x** | Stabil, mendukung PHP 8.3, dan merupakan satu-satunya baseline yang didukung starter kit Livewire resmi (`^12.0`). Laravel 13 belum didukung starter kit. |
| PHP | **8.3.33** (environment saat ini) | Memenuhi `laravel/framework ^8.2`; jangan upgrade PHP tanpa kebutuhan. |
| UI/Auth starter | **`laravel/livewire-starter-kit` v1.0.1** | Resmi, Blade + Livewire + Tailwind + Flux free, sesuai PRD/AGENT. |
| Komponen UI | **Flux UI free tier** | Tidak ada lisensi Pro; hindari komponen Pro. |
| CSS | Tailwind (versi bawaan starter kit) | Mobile-first, utility-first. |
| Test runner | **PHPUnit 11** (bawaan starter kit) | Konsisten, minim dependency tambahan. Pest tidak dipakai. |
| Formatter | **Laravel Pint** | Standar AGENT. |
| Database | **MySQL 8.4.3**, InnoDB, `utf8mb4_0900_ai_ci` | Server tersedia dan memenuhi minimum 8.0. |
| Timezone | Simpan **UTC**, tampilkan sesuai timezone business | Sesuai PRD Business Rule 13. |
| Currency | ISO 4217, default **IDR**, kolom `DECIMAL(14,2)` | Sesuai PRD/DATABASE. |
| Queue/cache/session | Driver **database** | MVP lokal tanpa Redis; Redis dapat ditambahkan di production. |
| Mail | **log** driver untuk lokal | Tidak mengirim email nyata; notifikasi email via queue di phase terkait. |
| Storage | Disk `local` + `public` untuk logo/branding | Validasi tipe/ukuran wajib. |

### Mengapa bukan Laravel 13

Laravel 13.46.0 memang stabil dan kompatibel dengan PHP 8.3, tetapi `laravel/livewire-starter-kit` v1.0.1 masih mengunci `laravel/framework ^12.0`. Memakai Laravel 13 berarti merakit ulang auth/UI manual di luar starter kit resmi â€” bertentangan dengan AGENT ("gunakan starter kit resmi", "jangan upgrade major tanpa persetujuan"). Upgrade ke Laravel 13 ditunda sampai starter kit resmi mendukung.

---

## 2. Struktur Modular Monolith

```text
app/
â”œâ”€ Domain/
â”‚  â”œâ”€ Identity/          # users, customer_profiles, auth support
â”‚  â”œâ”€ Platform/          # super admin, kategori, audit platform
â”‚  â”œâ”€ Tenant/            # businesses, business_users, settings
â”‚  â”œâ”€ Membership/        # memberships, status history, cards
â”‚  â”œâ”€ Loyalty/           # programs, rules, wallets, ledger, expiry
â”‚  â”œâ”€ Transactions/      # transactions, items, stamp engine
â”‚  â”œâ”€ Rewards/           # rewards, redemptions, QR tokens
â”‚  â”œâ”€ Notifications/     # in-app/email notifications
â”‚  â”œâ”€ Reporting/         # laporan & export
â”‚  â””â”€ Audit/             # activity_logs, audit viewer
â”œâ”€ Http/
â”‚  â”œâ”€ Controllers/       # tipis: authorize â†’ validate â†’ action â†’ response
â”‚  â”œâ”€ Requests/          # Form Request per use case
â”‚  â”œâ”€ Middleware/        # ResolveBusinessContext, EnsureBusinessActive, platform admin
â”‚  â””â”€ Policies/
â”œâ”€ Actions/              # satu use case = satu Action (atau per-domain Actions/)
â”œâ”€ Services/             # kalkulasi lintas action (StampRuleEvaluator, MemberNumberGenerator)
â”œâ”€ Events/ + Listeners/
â”œâ”€ Jobs/
â””â”€ Models/               # atau per-domain Models, dipilih konsisten di Phase 01
```

Aturan:

- Controller/Livewire component **tidak** memuat business logic.
- Setiap use case kritis dibungkus `DB::transaction` di Action/Service.
- Event/Listener dipakai untuk notifikasi setelah commit (`DB::afterCommit` / `ShouldDispatchAfterCommit`).
- Job membawa `business_id`; selalu validasi ulang tenant saat dijalankan.

---

## 3. Strategi Tenant Isolation

**Prinsip:** tenant context berasal dari route/session yang tervalidasi, bukan dari input client.

1. **Routing**
   - Area staff/owner: `/b/{business:slug}/...` dengan middleware `ResolveBusinessContext`.
   - Area platform: `/platform/...` dengan middleware `platform.admin` (hanya `super_admin`).
   - Area customer: route customer-scoped berdasarkan `auth()->user()` + `customer_profile`.

2. **`ResolveBusinessContext` middleware**
   - Ambil `business` dari route binding slug.
   - Pastikan user terautentikasi dan memiliki baris `business_users` dengan status aktif untuk business tersebut.
   - Simpan context pada container (`TenantContext` singleton): `business_id`, `business`, role/permission.
   - Tolak dengan 403/404 bila tidak berhak (jangan membocorkan keberadaan tenant lain).
   - Business berstatus `suspended`/`archived` memblokir operasi tulis staff; akses baca dibatasi kebijakan.

3. **Form Request**
   - `authorize()` memanggil Policy dengan `TenantContext`.
   - `business_id` dari payload **diabaikan/ditolak**; nilai diambil dari context.
   - `stamp_amount`, `price`, `reward_cost`, `status` final tidak pernah dipercaya dari client.

4. **Query scoping**
   - Gunakan `scopeForBusiness()`/repository yang mewajibkan `business_id` dari context.
   - Tidak memakai global scope yang mudah di-bypass pada MVP; bila nanti dipakai, bypass harus eksplisit + terdokumentasi (`withoutGlobalScopes` hanya di super admin/command).
   - Route model binding untuk resource tenant memakai scoped binding (`->scopeBindings()` atau `where('business_id', ...)`).

5. **Policies**
   - Satu Policy per resource: `BusinessPolicy`, `MembershipPolicy`, `LoyaltyProgramPolicy`, `TransactionPolicy`, `RewardPolicy`, `RedemptionPolicy`, `ReportPolicy`.
   - Permission granular per role tenant: `owner`, `manager`, `staff` (matriks final di Phase 02: `docs/ROLE_PERMISSION_MATRIX.md`).

6. **Super Admin**
   - Jalur terpisah, middleware eksplisit, akses lintas tenant tercatat di `activity_logs`.
   - Tidak memakai context tenant staff.

7. **Background jobs**
   - Serialisasi `business_id` + ID resource; resolve ulang; verifikasi resource milik tenant tersebut.
   - Command reconciliation/expiry juga wajib iterasi per tenant.

---

## 4. Stamp, Wallet, dan Ledger

| Keputusan | Detail |
|---|---|
| Sumber perhitungan | Server-side `StampRuleEvaluator`; client hanya mengirim data transaksi |
| Snapshot | Simpan snapshot rule/program (versi + konfigurasi) pada transaksi/ledger |
| Wallet | Unique `(business_id, membership_id, loyalty_program_id, cycle_number)`; saldo ringkasan untuk performa |
| Ledger | Append-only: `earn`, `redeem`, `expire`, `adjustment`, `reversal`, `reset`; delta signed |
| Immutability | Cegah `update`/`delete` pada `stamp_ledgers` lewat guard model; koreksi via reversal |
| Locking | `lockForUpdate()` pada wallet, stok reward, dan token; semua dalam `DB::transaction` |
| Balance | Tidak boleh negatif; reversal yang menabrak stamp yang sudah dipakai ditolak dengan `ReversalRequiresReviewException`, tanpa membuat utang/pending debt |
| Idempotency | Tabel `idempotency_keys` unik per `(business_id, scope, key)` + hash payload; simpan referensi hasil |
| Double earn | Unique source reference (mis. `(transaction_id, type)`) + idempotency |
| Expiry | Config per program; ledger earn menyimpan `expires_at`; job idempotent membuat ledger `expire` |
| Versioning program | Phase 05: `loyalty_program_versions` menyimpan snapshot JSON immutable program + aturan; versi baru saat aktivasi dan setiap perubahan saat status bukan `draft` |
| Konflik program | Program aktif yang periodenya tumpang tindih hanya boleh memakai `stacking_mode` sama + `priority` berbeda; stacking `priority` mewajibkan prioritas aturan unik |
| Manual adjustment | Bukan tipe aturan earn; operasi ledger Phase 06 dengan izin `loyalty.manage` + alasan wajib |

**Keputusan Phase 06 untuk expiry per lot:** `deduct_cost` + expiry yang akurat memerlukan tabel `stamp_lot_consumptions` (atau `remaining_stamps` pada ledger `earn`). Keputusan Phase 05: tambahkan `stamp_lot_consumptions` pada migration Phase 06; Phase 05 tidak membuat tabel/LOGIKA expiry. Ini menutup open design sebelumnya tanpa mengarang skema di phase yang salah.

**Mode program:** `reset_on_reward` **atau** `deduct_cost`, dipilih eksplisit per program/reward. Satu redemption tidak menjalankan keduanya.

### 4.1 Review baseline `docs/database_schema.sql`

Baseline 413 baris sudah mencakup seluruh tabel pada `DATABASE.md` + `ERD.md`. Temuan yang harus ditangani saat migration:

| Temuan | Rencana |
|---|---|
| FK hanya menjamin keberadaan row, bukan konsistensi `business_id` | Validasi tenant-aware di Action/Service + test; pertimbangkan unique `(business_id, id)` dan composite FK di migration |
| `stamp_ledgers` unique `(business_id, idempotency_key)` tetapi NULL boleh berulang | Wajibkan idempotency key untuk earn/reversal di application layer; tambah unique source reference yang tegas |
| Tidak ada CHECK saldo wallet â‰¥ 0 | Tambah `CHECK (balance_stamps >= 0)` di migration (MySQL 8 mendukung) + test |
| `businesses.category` VARCHAR tanpa tabel kategori | Keputusan Phase 03: tabel `business_categories` + FK atau enum terkontrol |
| `business_users.status=invited` tanpa token undangan | Phase 03: signed URL atau tabel `business_invitations` dengan expiry |
| `reset_on_reward` | Tutup wallet cycle lama, buat cycle baru; mode tersimpan di redemption |
| Tabel standar Laravel (`sessions`, `cache`, `jobs`, `failed_jobs`, `password_reset_tokens`) belum ada | Dibuat oleh migration bawaan starter kit Phase 01 |
| `notifications` adalah tabel kustom | Gunakan model/relasi kustom, bukan `Notifiable` default tanpa penyesuaian |
| `activity_logs` tanpa `updated_at` | Sesuai sifat append-only; jangan update row audit |

---

## 5. Reward & QR Redemption

- Token QR redemption: `random_bytes(32)` â†’ encoded URL-safe; **disimpan sebagai SHA-256 hash**; token mentah hanya ditampilkan sekali ke customer.
- `redemption_tokens`: unik `token_hash`, expiry pendek (default 2 menit), `consumed_at`, terikat `business_id`, `membership_id`, `reward_id`, `redemption_id`.
- QR member (identitas) **berbeda** dari QR redemption; hanya untuk lookup, tidak memberi stamp/reward.
- Alur: request â†’ scan (staff tenant berwenang) â†’ **konfirmasi** â†’ post redemption + ledger atomik.
- Rate limit endpoint QR; token tidak pernah masuk log/audit payload.
- Stok dan saldo dikunci saat konfirmasi; double submit idempotent; cancel membuat reversal + restore stok sesuai kebijakan.

---

## 6. Strategi Testing

- **PHPUnit 11** + `RefreshDatabase`.
- Test DB: **MySQL `memberku_test`** (bukan SQLite) agar unique composite, FK, check constraint, dan `lockForUpdate` teruji realistis.
- Test suite berlapis:
  1. Unit â€” `StampRuleEvaluator`, kalkulasi nominal/rounding/cap/stacking, expiry.
  2. Feature â€” route, Form Request, Policy, tenant context, auth flow.
  3. Security/IDOR â€” matriks cross-tenant untuk membership, transaksi, reward, ledger, redemption, staff, laporan.
  4. Integrity â€” double submit, concurrent redemption, reversal, no negative balance, ledger immutability.
- Concurrency test dijalankan dengan koneksi/process terpisah; batasan Windows didokumentasikan.
- CI: workflow GitHub Actions disiapkan bila remote tersedia; job: `pint --test`, `php artisan test`.

---

## 7. Bootstrap Phase 01 (rencana teknis)

Workspace sudah berisi dokumen, sehingga starter kit tidak bisa di-`create-project` langsung ke root.

1. `composer create-project laravel/livewire-starter-kit <temp-dir>` di luar workspace.
2. Salin isi project ke root **tanpa menimpa** `PRD.md`, `AGENT.md`, `README.md`, `docs/`, `.gitignore` (gabungkan aturan).
3. Salin `docs/database_schema.sql` â†’ `database/schema.sql` sebagai artefak referensi; **jangan** dieksekusi langsung. Migration Laravel tetap sumber eksekusi.
4. Buat database `memberku` + `memberku_test`, user MySQL aplikasi (least privilege, hanya lokal).
5. `.env.example` (placeholder, tanpa secret):

```dotenv
APP_NAME=MEMBERKU
APP_ENV=local
APP_TIMEZONE=UTC
APP_LOCALE=id
APP_FALLBACK_LOCALE=en
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=memberku
DB_USERNAME=memberku
DB_PASSWORD=
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
MAIL_MAILER=log
FILESYSTEM_DISK=local
```

6. Paksa session MySQL `+00:00` melalui `config/database.php` (`'timezone' => '+00:00'`).
7. `php artisan migrate`, health check `/up`, landing page, error pages 403/404/500.
8. Pint, test smoke, README instalasi, CI opsional.

---

## 8. Keputusan Operasional

| Topik | Keputusan |
|---|---|
| Logging | Struktur default Laravel; jangan log password/token/OTP/PII berlebihan |
| Backup | Di luar MVP lokal; runbook disiapkan Phase 10/11 |
| Scheduler | `php artisan schedule:work` untuk lokal; expiry & notifikasi via scheduler |
| Queue | `database`; worker lokal `php artisan queue:work` |
| File upload | Validasi MIME + ukuran; simpan di `storage/app/public`, bukan `public/` langsung |
| Migrasi | Migration Laravel sumber kebenaran; `database/schema.sql` (bila tersedia) hanya referensi |
| Penghapusan data | Tidak ada delete fisik untuk transaksi/ledger/redemption; gunakan status/soft delete terbatas |

---

## 9. Risiko

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Baseline schema tidak memakai composite tenant FK | Row tenant lain bisa dirujuk via ID | Validasi tenant-aware di service + IDOR test; pertimbangkan composite FK |
| Expiry per lot belum terwakili penuh | Saldo expiry bisa salah setelah deduct | Desain lot consumption sebelum Phase 06 |
| Starter kit memakai Volt | Campuran gaya komponen | Area bisnis memakai class-based Livewire; halaman auth boleh tetap Volt |
| Windows + concurrency test | Test row lock tidak selalu deterministik | Gunakan MySQL, proses terpisah; dokumentasikan batasan |
| Disk 10.4 GB | Build gagal | Bersihkan cache, pantau ukuran `vendor`/`node_modules` |
| Flux free tier terbatas | UI tidak bisa memakai komponen Pro | Desain ulang dengan komponen free/Tailwind |
| Service MySQL ganda | Konflik port | Jangan start Windows service `mysql` |

---

## 10. Checklist Keputusan Phase 00

- [x] Versi runtime dan database terverifikasi
- [x] Framework dan starter kit dipilih serta kompatibel
- [x] Test runner ditetapkan (PHPUnit)
- [x] Strategi tenant isolation terdokumentasi
- [x] Strategi ledger/idempotency/QR terdokumentasi
- [x] Gap & blocker tercatat
- [x] `database_schema.sql` ditemukan di `docs/` dan direview (413 baris)

---

## 11. Catatan Implementasi Phase 01

| Item | Hasil aktual |
|---|---|
| Laravel | 12.77.0 (`composer.lock` dibuat) |
| Starter kit | `laravel/livewire-starter-kit` v1.0.1 |
| Livewire | **3.8.14**, dipin `^3.8.3` di `composer.json` |
| Volt / Flux | 1.11.2 / 2.22.0 (free tier) |
| Database | `memberku`, `memberku_test`; user lokal `memberku` |
| Session DB | `+00:00`, kolasi `utf8mb4_0900_ai_ci` (terverifikasi via test) |
| Landing page | `resources/views/welcome.blade.php` (brand MEMBERKU, mobile-first) |
| Error pages | kustom `errors/403`, `errors/404`, `errors/500` |
| Health check | `/up` (bawaan Laravel) |
| CI | `.github/workflows/ci.yml` (PHP 8.3, MySQL 8.4, build, Pint, PHPUnit) |

### Alasan pin Livewire 3

`laravel/livewire-starter-kit` v1.0.1 tidak mengunci `livewire/livewire`. Composer awalnya menarik **Livewire 4.4.12**, yang memakai default layout `layouts::app` dan membuat halaman settings gagal (`No hint path defined for [layouts]`). Starter kit masih mengandalkan layout `components.layouts.app` (Livewire 3).

Keputusan: pin **`livewire/livewire:^3.8.3`**. Versi awal 3.8.0 juga terkena **CVE-2026-81887** (DOM-based XSS); `^3.8.3` dan update ke **3.8.14** menutup advisory. `composer audit` bersih.

### Penyimpangan kecil dari starter kit

- `tests/Pest.php` dihapus karena project konsisten memakai PHPUnit dan tidak menginstal Pest.
- Workflow bawaan (`tests.yml` SQLite/PHP 8.4 dan `lint.yml` auto-commit + Flux credentials) diganti `ci.yml` yang memakai MySQL 8.4, PHP 8.3, dan `pint --test`.
- `docs/database_schema.sql` disalin ke `database/schema.sql` sebagai artefak referensi; migration tetap sumber eksekusi.
- `config/database.php` koneksi MySQL mendapat `timezone` dari `DB_TIMEZONE` (default `+00:00`).


---


## 12. Catatan Implementasi Phase 02

| Item | Keputusan / hasil |
|---|---|
| Auth | Starter kit Volt dipertahankan; `User` implements `MustVerifyEmail` |
| Status akun | `users.status`: `pending` saat registrasi, `active` setelah verifikasi, `blocked` ditolak saat login dan diputus dari sesi |
| Customer profile | Dibuat otomatis pada event `Registered`; field profil lengkap disiapkan untuk Phase 04 |
| Role tenant | Enum `owner`, `manager`, `staff` pada `business_users`; unique `(business_id, user_id)` |
| Permission | Matrix kode `BusinessRole::permissions()` + enum `Permission`; tanpa role global untuk staff |
| Platform role | `users.platform_role = super_admin`; middleware `super.admin`; tanpa `Gate::before` |
| Tenant context | Route `{business}` (slug) + `BusinessContextResolver`; wajib membership `active` dan business `active` |
| Session context | `current_business_id` hanya hint; selalu divalidasi ulang, nilai tenant lain ditolak 403 |
| IDOR | `BusinessContext::owns()` membandingkan `business_id`; known ID tenant lain -> 404 |
| Rate limit | Login 5/menit, registrasi 5/menit, reset 5/menit, resend verifikasi 3/menit |
| Audit | Tabel `activity_logs`; login/logout, invite, role change, deactivate, platform access, promosi super admin |
| Super admin CLI | `php artisan memberku:promote-super-admin {email}` |

### Batas Phase 02

Invite email, penerimaan undangan, CRUD staff, dan onboarding tenant belum memiliki UI; itu scope Phase 03. `BusinessUserService` sudah menyediakan operasi dan audit agar UI Phase 03 tidak menduplikasi logika.

---

## 13. Catatan Implementasi Phase 03

| Item | Keputusan / hasil |
|---|---|
| Kategori usaha | Tabel `business_categories` + FK `businesses.business_category_id` (`nullOnDelete`), bukan enum; 8 kategori awal di-seed migration |
| Status usaha | Enum `pending`, `active`, `suspended`, `archived`; perubahan hanya oleh super admin via `BusinessService::changeStatus` dan diaudit |
| Onboarding | Middleware `ResolveOnboardingContext`: owner aktif, status `pending`/`active`; `suspended`/`archived` ditolak |
| Route binding | `Route::model('business', Business::class)` agar halaman Volt dan controller sama-sama resolve slug |
| Slug | Unik global termasuk baris soft-delete; suffix otomatis `-2`, `-3`, dst. |
| Pengaturan tenant | Prefix/padding/format nomor member + `brand_color` disimpan pada `businesses`; prefix di-uppercase |
| Logo | Disk `public`, direktori `business-logos/{id}/`, validasi image + MIME + maks 2 MB, file lama dihapus |
| Undangan staff | `business_invitations` menyimpan `token_hash` SHA-256, expiry 7 hari, status accepted/declined/cancelled |
| Token sekali pakai | Token dirotasi setelah accept/decline/cancel/resend; lookup hanya lewat hash |
| Manajemen tim | Owner (`staff.manage`) dapat invite/ubah role/nonaktif/aktifkan ulang; role owner dilindungi |
| Area platform | `/platform`, `/platform/businesses`, `/platform/categories` hanya untuk `super.admin`, akses diaudit |
| Isolasi tenant | Semua route operasional memakai `business.context`; test lintas tenant memastikan 403/404 tanpa kebocoran data |
| UI | Volt page: `business.register`, `business.settings`, `business.team`, `invitations.show`, `platform.businesses`, `platform.categories` |
| Audit | `business.*`, `business_user.invitation_*`, `business_user.reactivated`, dan `business_category.*` |
| Test | `BusinessOnboardingTest`, `StaffInvitationTest`, `TeamManagementTest`, `BusinessManagementTest`, `BusinessCategoryTest` |

### Batas Phase 03

Fitur customer, membership, kartu digital, loyalty, transaksi, reward, dan laporan belum dimulai; itu scope Phase 04 dan seterusnya. Membership staff yang diterima sudah aktif dan dapat membuka dashboard kosong sampai fitur operasional tersedia.

---

## 14. Catatan Implementasi Phase 04

| Item | Keputusan / hasil |
|---|---|
| Referensi customer | `memberships.customer_id` → `users` (akun global), bukan `customer_profiles`; profil detail tetap di `customer_profiles` one-to-one |
| Nomor member | Generator atomik `businesses.member_number_sequence` di-increment dalam transaksi + `lockForUpdate`; format `{prefix}-{number}` dari pengaturan tenant, unik per usaha |
| Join idempotent | `MembershipService::join()` memeriksa `(business_id, customer_id)` di dalam transaksi; duplikat dikembalikan tanpa membuat baris/nomor baru |
| Status membership | Enum `pending`, `active`, `suspended`, `expired`, `cancelled`; transisi tervalidasi ketat, alasan wajib untuk suspend/expire/cancel; `cancelled` terminal |
| Histori status | `membership_status_histories` append-only (tanpa `updated_at`) |
| Kartu & QR identitas | `membership_cards.public_code` terenkripsi (`encrypted` cast) agar bisa dirender ulang; `public_code_hash` SHA-256 unik per business untuk lookup |
| QR lookup | `findByIdentityCode` selalu scoped ke `business_id`; kode tenant lain → tidak ditemukan; QR identitas hanya lookup, bukan stamp/reward |
| QR generator | `bacon/bacon-qr-code` `^3.1` (render SVG server-side via `QrCodeService`) |
| Join oleh staff | `joinByStaff` hanya untuk akun yang sudah terdaftar (email/HP exact match); tidak membuat akun baru |
| Kedaluwarsa | Command `memberku:expire-memberships` + schedule harian `00:05` |
| Dashboard terpadu | `/dashboard` tidak lagi me-redirect staff ke dashboard usaha; menampilkan profil, membership customer, dan usaha staff |
| Enforcement | Policy `MembershipPolicy`; route staff memakai `business.context`; kartu customer memakai `customer_id = auth()->id()` |
| UI | Volt: `membership.join`, `membership.index`, `membership.show`, `membership.scan`, `membership.card`; profil customer ditambahkan ke `settings.profile` |
| Audit | `membership.joined`, `membership.status_changed`, `customer.profile_updated` |
| Test | `MembershipServiceTest` (16), `MembershipHttpTest` (13); total suite 166 passed / 503 assertions |

### Batas Phase 04

Loyalty program, aturan stamp, transaksi, reward, dan laporan belum dimulai (Phase 05+). Kartu digital menampilkan identitas saja; saldo/riwayat menyusul.

---

## 15. Catatan Implementasi Phase 06

| Item | Keputusan / hasil |
|---|---|
| Sumber stamp | `TransactionService` memanggil `StampRuleEvaluator` server-side; client hanya mengirim item/nominal/waktu |
| Status transaksi | Enum `TransactionStatus`: `draft`, `completed`, `voided`, `refunded`, `partially_refunded`; hanya `completed` memberi stamp |
| Multi-program | Setiap program aktif dievaluasi independen dengan wallet/ledger sendiri; `priority` hanya mengatur urutan evaluasi |
| Nomor transaksi | Counter `businesses.transaction_number_sequence` + `lockForUpdate`; format `TRX-{6 digit}` unik per usaha |
| Snapshot | `transactions.rule_snapshot` + `stamp_ledgers.rule_snapshot` menyimpan program, versi, rules, dan hasil evaluasi |
| Idempotency | Tabel generik `idempotency_keys` unik `(business_id, scope, key)` + hash payload; ledger punya unique `(business_id, idempotency_key)` |
| Wallet | `loyalty_wallets` unik per membership/program/cycle dengan `CHECK (balance_stamps >= 0)`; dibuat lazily |
| Ledger | Append-only `stamp_ledgers` tanpa `updated_at`; guard model menolak update/delete |
| Lot | `stamp_lot_consumptions` menautkan earn/adjustment positif ke konsumsi FIFO; sisa lot dihitung dari selisih |
| Expiry | Satu ledger `expire` per earn lot, key `expire:{earn_ledger_id}`; command idempotent + schedule 00:15 |
| Void/refund | Reversal hanya membalik lot yang tersisa; refund memakai target kumulatif `floor(earned × refunded / total)` dan `reversed_stamps` |
| Reversal batal | Jika stamp sudah dipakai redeem/adjustment, reversal ditolak `ReversalRequiresReviewException` + audit `transaction.reversal_blocked`; tidak membuat utang |
| Adjustment | Operasi ledger `adjustment` dengan `loyalty.manage` + alasan; delta negatif mengonsumsi lot FIFO |
| Reconciliation | `memberku:reconcile-loyalty-wallets` membandingkan `balance_stamps` dengan `SUM(stamps_delta)`; `--fix` hanya menyelaraskan saldo dan audit |
| UI | Volt `transactions.index/create/show`, panel saldo + adjustment di `membership.show`, `membership.history` untuk customer, menu sidebar Transaksi |
| Test | 30 test Phase 06; total suite 243 passed / 686 assertions |

### Batas Phase 06

Reward, redemption, QR redemption, laporan, dan notifikasi belum dimulai (Phase 07+). Konkurensi
divalidasi dengan row lock dan unique constraint; simulasi proses paralel penuh dibatasi oleh
environment Windows pengembangan.

---

## 16. Catatan Implementasi Phase 07

| Item | Keputusan / hasil |
|---|---|
| Status reward | Enum `RewardStatus`: `draft`, `active`, `inactive`, `ended`; `ended` terminal; hanya `draft` tanpa riwayat yang boleh dihapus |
| Kelayakan | `RedemptionService::eligibility()` menggabungkan kepemilikan tenant, status membership/reward/program, periode, stok, kuota per member, dan saldo wallet |
| Mode efektif | `reward.redemption_mode ?? program.accumulation_mode`; `deduct_cost` → ledger `redeem` −cost; `reset_on_reward` → ledger `reset` −seluruh saldo siklus; keduanya konsumsi lot FIFO |
| Token QR | 32 byte acak di-encode URL-safe base64; hanya hash SHA-256 (`token_hash`) tersimpan; TTL 2 menit; satu baris token per redemption; reissue menghapus + membuat ulang |
| Status redemption | `pending`, `confirmed`, `fulfilled`, `cancelled`, `expired`; pending/confirmed/fulfilled memegang kuota; stok & stamp hanya dipotong saat confirm |
| Nomor penukaran | `businesses.redemption_number_sequence` + `lockForUpdate`; format `RDM-{6 digit}` unik per usaha |
| Idempotency | Scope `redemption.request/staff_redeem/confirm/fulfill/cancel`; ledger key `redeem:{id}`/`reset:{id}` dan `redeem-cancel:{id}`; `redemption.request` memakai `idempotency_key` di `reward_redemptions` |
| Pembatalan | pending: tak mengubah apa pun; confirmed: ledger `reversal` +stamp, hapus `stamp_lot_consumptions` dari ledger redeem/reset, restore stok, `stamps_restored`; fulfilled/expired ditolak |
| Lifetime accounting | `Reversal` dengan `redemption_id` mengurangi `lifetime_redeemed` (bukan `lifetime_earned`); `Redeem`/`Reset` menambah `lifetime_redeemed`; `Reset` bukan lagi penambah saldo |
| Expiry wallet | `StampExpiryService::expireDueForWallet()` dipanggil sebelum membebankan stamp agar redeem tidak menarik lot yang sudah kedaluwarsa |
| Stok | `CHECK (stock_quantity IS NULL OR redeemed_quantity <= stock_quantity)` + row lock reward saat confirm |
| QR rendering | `bacon/bacon-qr-code` `^3.1` via `QrCodeService::svg()`; payload = token mentah, dirender server-side |
| UI | Volt `rewards.index`, `rewards.show`, `redemptions.index`, `redemptions.show`, `membership.rewards`; sidebar Reward & Penukaran |
| Test | 42 test Phase 07; total suite 285 passed / 830 assertions |

### Batas Phase 07

Laporan, notifikasi, dan PWA belum dimulai (Phase 08+).

---

## 17. Catatan Implementasi Phase 08

| Item | Keputusan / hasil |
|---|---|
| Tabel notifikasi | `notifications` dengan `user_id` (cascade), `business_id` nullable (`nullOnDelete`), `type` (120), `title` (180), `body`, `data` JSON, `read_at`; index `(user_id, read_at, created_at)` |
| Preferensi | `users.notification_preferences` JSON `{ in_app: [...], email: [...] }`; kehadiran kategori = aktif; default semua aktif; fallback default hanya untuk nilai `null` |
| Enum kategori | `NotificationType`: `transaction_completed`, `membership_status_changed`, `redemption_confirmed`, `redemption_fulfilled`, `redemption_cancelled`, `redemption_expired`, `stamps_expired` |
| Service | `NotificationService::dispatch()` menulis in-app + email (`CustomerNotification`, channel `mail`), menghormati preferensi per kategori; `markRead`/`markAllRead`/`updatePreferences` |
| Timing dispatch | Dispatch dipanggil sinkron (bukan `DB::afterCommit`) karena callback `afterCommit` tidak dieksekusi saat test memakai trait `DatabaseTransactions`; baris notifikasi tetap ditulis atomik di dalam transaksi domain, dan email memakai `MAIL_MAILER=array` saat test |
| Data aman | `data` tidak memuat raw token/ID; hanya `member_number`/`redemption_number`/`transaction_number`/jumlah stamp; body selalu memuat nama usaha |
| Otorisasi | `NotificationPolicy` (`view`/`update` cek `user_id`) + `Route::model('notification', ...)`; query Volt scoped `user_id` |
| Hook event | `TransactionService::complete` (hanya saat baru selesai + `totalStamps > 0`), `MembershipService::changeStatus`/`expireDue`, `RedemptionService` confirm/fulfill/cancel/expire, `StampExpiryService::expireLot` |
| Stamp progress/expiry | `LoyaltyWallet::nextExpiry()` (lot earn aktif terdekat) di `membership.history`; progress bar saldo→biaya di `membership.rewards` |
| PWA | `public/manifest.webmanifest` + `public/icons/icon.svg`; `<link rel="manifest">` + `<meta name="theme-color">` di `partials/head.blade.php`; service worker offline didefer |
| UI | Volt `notifications.index`, `settings.notifications`; item sidebar "Notifikasi" + badge unread |
| Test | `NotificationServiceTest`, `NotificationPreferencesTest`, `NotificationHttpTest`, `NotificationIntegrationTest`, `StampProgressTest`, `CustomerExperienceTest`; total suite 316 passed / 922 assertions |
| QA manual | `docs/CUSTOMER_UX_CHECKLIST.md` |

### Batas Phase 08

Service worker offline caching penuh, web push, preferensi per usaha, dan digest notifikasi ditunda. Laporan/import-export tetap Phase 09.

---

## 18. Catatan Implementasi Phase 10

| Item | Keputusan / hasil |
|---|---|
| Model langganan | Satu baris `business_subscriptions` per usaha (unique `business_id`); histori append-only di `subscription_events`, bukan menimpa baris |
| Paket | `subscription_plans` menyimpan harga, interval, hari trial, kuota, dan fitur JSON; `NULL` pada kuota berarti tanpa batas |
| Paket default | Wajib aktif dan memuat semua fitur agar tenant existing tidak kehilangan akses; kode default dapat diatur via `PLATFORM_DEFAULT_PLAN` |
| Status | `trial`, `active`, `past_due`, `suspended`, `cancelled`, `expired`; transisi divalidasi di `SubscriptionStatus::canTransitionTo()` dan `SubscriptionService` |
| Akses | `trial`/`active`/`past_due` boleh operasional; `suspended`/`cancelled`/`expired` diblokir. Halaman billing tetap terbuka untuk owner/manager |
| Masa tenggang | `past_due` menyimpan `grace_ends_at = now + PLATFORM_PAST_DUE_GRACE_DAYS`; scheduler memindahkan ke `suspended` setelah lewat |
| Kuota | Staff/member/program dihitung live; volume transaksi memakai `subscription_usage_counters` per periode. Pengecekan memakai row lock di dalam DB transaction |
| Konsumsi transaksi | Hanya pada transisi nyata `draft` menjadi `completed`, sehingga idempotent double-complete tidak menggandakan pemakaian |
| Entitlement | Middleware `subscription.active` + `plan.feature:<feature>`; route fitur yang tidak tersedia menghasilkan 403 |
| Provisioning | Observer `Business` membuat trial pada paket default saat tenant baru dibuat; migration backfill tenant lama sebagai `active` |
| Billing | Provider-agnostic. Kolom `billing_provider`/`external_*` nullable untuk referensi manual; tidak ada API key, webhook, atau auto-charge |
| Monitoring | `memberku:heartbeat` (scheduler) + job `RecordQueueHeartbeat` (queue) menulis `platform_heartbeats`; halaman operasional menampilkan pending/reserved/failed job |
| Retensi | `PLATFORM_BACKUP_RETENTION_DAYS` dan `PLATFORM_DATA_RETENTION_DAYS`; prosedur di `docs/BACKUP_RESTORE.md` |
| Test | 22 test Phase 10; total suite 345 passed / 1063 assertions |

### Batas Phase 10

- Provider pembayaran belum dipilih; invoice, pajak, prorasi, dan webhook billing belum diimplementasikan.
- Backup/restore adalah runbook operasional, bukan fitur in-app.
- Template email khusus platform belum dipisahkan dari pipeline notifikasi existing.
- Queue worker harus berjalan agar heartbeat queue terdeteksi.
