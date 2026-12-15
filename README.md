# MEMBERKU

Platform **Membership & Loyalty Multi-Usaha** (SaaS multi-tenant) berbasis Laravel + MySQL, dengan UI Blade/Livewire + Tailwind.

> Status: **Phase 10 — SaaS Subscription & Platform Operations selesai.** Paket langganan, kuota, entitlement fitur, siklus trial/past due/suspended, halaman billing tenant, pengelolaan langganan Super Admin, monitoring scheduler/queue, serta dokumentasi operasional tersedia. Billing provider nyata belum diaktifkan (menunggu keputusan penyedia pembayaran).

## Stack

| Komponen | Versi / keputusan |
|---|---|
| PHP | 8.3.33 |
| Laravel | 12.77.0 |
| Livewire | 3.8.14 (dipin `^3.8.3`) |
| Volt / Flux | 1.11.2 / 2.22.0 (Flux free tier) |
| Database | MySQL 8.4.3, InnoDB, `utf8mb4_0900_ai_ci` |
| Test / format | PHPUnit 11, Laravel Pint |
| Queue / cache / session | database driver (lokal) |

## Dokumen

| Dokumen | Isi |
|---|---|
| [`PRD.md`](PRD.md) | Requirement produk, persona, business rules, acceptance criteria |
| [`AGENT.md`](AGENT.md) | Aturan kerja agent/developer, keamanan, arsitektur |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Desain database & aturan integritas |
| [`docs/ERD.md`](docs/ERD.md) | Entity relationship diagram |
| [`docs/database_schema.sql`](docs/database_schema.sql) | Baseline DDL MySQL 8 (referensi; bukan pengganti migration) |
| [`docs/ROADMAP.md`](docs/ROADMAP.md) | Rencana phase 00–11 |
| [`docs/PROMPTS_OPENCODE.md`](docs/PROMPTS_OPENCODE.md) | Prompt kerja per phase |
| [`docs/ENVIRONMENT_REPORT.md`](docs/ENVIRONMENT_REPORT.md) | Hasil audit environment aktual |
| [`docs/TECHNICAL_DECISIONS.md`](docs/TECHNICAL_DECISIONS.md) | Keputusan stack, arsitektur, tenant isolation, testing |
| [`docs/ONBOARDING.md`](docs/ONBOARDING.md) | Alur onboarding usaha, status tenant, undangan staff, area platform |
| [`docs/MEMBERSHIP.md`](docs/MEMBERSHIP.md) | Alur customer, join membership, nomor member, status + histori, kartu & QR identitas |
| [`docs/LOYALTY.md`](docs/LOYALTY.md) | Program loyalitas, aturan stamp, stacking, versioning, dan contoh konfigurasi |
| [`docs/TRANSACTIONS.md`](docs/TRANSACTIONS.md) | Transaksi, status, wallet, ledger, expiry, reversal, adjustment, command |
| [`docs/REWARDS.md`](docs/REWARDS.md) | Reward, kelayakan, penukaran staff & QR, pembatalan/reversal, command |
| [`docs/NOTIFICATIONS.md`](docs/NOTIFICATIONS.md) | Notifikasi in-app + email, preferensi, kategori, keamanan |
| [`docs/CUSTOMER_UX_CHECKLIST.md`](docs/CUSTOMER_UX_CHECKLIST.md) | QA checklist manual responsive & aksesibilitas konsumen |
| [`docs/ROLE_PERMISSION_MATRIX.md`](docs/ROLE_PERMISSION_MATRIX.md) | Matrix role tenant/platform, permission, dan enforcement |
| [`docs/PLATFORM_OPERATIONS.md`](docs/PLATFORM_OPERATIONS.md) | Paket SaaS, status langganan, kuota, entitlement, monitoring platform |
| [`docs/BACKUP_RESTORE.md`](docs/BACKUP_RESTORE.md) | Runbook backup, verifikasi, restore, dan retensi |
| [`docs/STAGING_DEPLOYMENT.md`](docs/STAGING_DEPLOYMENT.md) | Langkah deploy staging, scheduler/queue, smoke test, rollback |
| [`docs/PHASE_CHECKLIST.md`](docs/PHASE_CHECKLIST.md) | Checklist & status tiap phase |

## Prasyarat

- PHP 8.3+ dengan ekstensi `pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `intl`, `gd`, `zip`
- Composer 2
- Node.js 22+ dan npm
- MySQL 8.0+ (environment pengembangan memakai 8.4.3)

## Setup lokal

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Buat database dan user aplikasi (ganti password placeholder):

```sql
CREATE DATABASE memberku CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE memberku_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE USER 'memberku'@'localhost' IDENTIFIED BY 'ganti-password-lokal';
CREATE USER 'memberku'@'127.0.0.1' IDENTIFIED BY 'ganti-password-lokal';

GRANT ALL PRIVILEGES ON memberku.* TO 'memberku'@'localhost';
GRANT ALL PRIVILEGES ON memberku.* TO 'memberku'@'127.0.0.1';
GRANT ALL PRIVILEGES ON memberku_test.* TO 'memberku'@'localhost';
GRANT ALL PRIVILEGES ON memberku_test.* TO 'memberku'@'127.0.0.1';
```

Isi `DB_USERNAME` dan `DB_PASSWORD` di `.env`, lalu:

```powershell
php artisan migrate
npm install
npm run build
php artisan serve
```

Buka `http://localhost:8000`. Health check tersedia di `/up`.

## Akun, role, dan konteks usaha

- Registrasi membuat akun global + `customer_profiles`, dengan status awal `pending` sampai email diverifikasi.
- Verifikasi email mengaktifkan akun. Login akun `blocked` ditolak dan sesi aktifnya diputus.
- Role tenant (`owner`, `manager`, `staff`) disimpan per usaha di `business_users`; tidak ada role staff global.
- Customer adalah akun tanpa membership staff aktif.
- Satu customer dapat menjadi member di banyak usaha, tetapi hanya satu membership per usaha (`memberships` unique `(business_id, customer_id)`). Nomor member unik per usaha.
- Usaha baru berstatus `pending`; owner melengkapi onboarding lalu super admin mengaktifkannya. `suspended`/`archived` diblokir total.
- Undangan staff memakai token hash sekali pakai (7 hari) dan hanya dapat diterima akun dengan email yang dituju.
- Konteks usaha diambil dari route `{business}` dan divalidasi ulang terhadap `business_users` aktif. Session hanya menyimpan hint `current_business_id`, bukan sumber authorization.
- Super admin memakai role platform terpisah (`users.platform_role`) dan route `/platform`, bukan role tenant.
- Matrix lengkap: [`docs/ROLE_PERMISSION_MATRIX.md`](docs/ROLE_PERMISSION_MATRIX.md).

### Route utama

| Method | Route | Akses |
|---|---|---|
| GET | `/dashboard` | Akun terverifikasi; dashboard akun terpadu (profil, membership, usaha staff) |
| GET | `/businesses/create` | Akun terverifikasi; daftarkan usaha baru |
| GET | `/onboarding/{business:slug}` | Owner pada usaha `pending`/`active` |
| GET | `/app` | Anggota aktif; masuk ke konteks usaha terakhir/pertama |
| GET | `/app/{business:slug}` | Anggota aktif usaha tersebut |
| GET | `/app/{business:slug}/settings` | Anggota dengan `business.update` |
| GET | `/app/{business:slug}/team` | Anggota dengan `staff.view` |
| GET | `/app/{business:slug}/team/{businessUser}` | Anggota aktif dengan `staff.view`; resource diperiksa tenant |
| GET | `/app/{business:slug}/members` | Anggota dengan `membership.view`; daftar + pencarian member |
| GET | `/app/{business:slug}/members/scan` | Anggota dengan `membership.view`; lookup kode QR |
| GET | `/app/{business:slug}/members/{membership}` | Anggota dengan `membership.view`; detail + ubah status |
| GET | `/app/{business:slug}/loyalty` | Anggota dengan `loyalty.view`; daftar + buat program |
| GET | `/app/{business:slug}/loyalty/{program}` | Anggota dengan `loyalty.view`; aturan, status, pratinjau (tulis butuh `loyalty.manage`) |
| GET | `/app/{business:slug}/transactions` | Anggota dengan `transaction.view`; daftar + filter transaksi |
| GET | `/app/{business:slug}/transactions/create` | Anggota dengan `transaction.create`; catat transaksi baru |
| GET | `/app/{business:slug}/transactions/{transaction}` | Anggota dengan `transaction.view`; detail, complete/void/refund sesuai izin |
| GET | `/app/{business:slug}/rewards` | Anggota dengan `reward.view`; katalog reward (kelola butuh `reward.manage`) |
| GET | `/app/{business:slug}/rewards/{reward}` | Anggota dengan `reward.view`; detail + penukaran staff (butuh `reward.redeem`) |
| GET | `/app/{business:slug}/redemptions` | Anggota dengan `reward.redeem`; daftar + konfirmasi token QR |
| GET | `/app/{business:slug}/redemptions/{redemption}` | Anggota dengan `reward.redeem`; detail, fulfill, cancel |
| GET | `/app/{business:slug}/reports` | Anggota dengan `report.view`; laporan + export (paket harus memuat `reports`) |
| GET | `/app/{business:slug}/audit` | Anggota dengan `audit.view` (paket harus memuat `audit`) |
| GET | `/app/{business:slug}/billing` | Anggota dengan `billing.view`; paket, kuota, status, dan riwayat langganan |
| GET | `/join/{business:slug}` | Akun terverifikasi; join membership / lihat existing |
| GET | `/my/memberships/{membership}` | Pemilik membership; kartu member digital |
| GET | `/my/memberships/{membership}/history` | Pemilik membership; riwayat transaksi + stamp |
| GET | `/my/memberships/{membership}/rewards` | Pemilik membership; katalog reward + minta/terbitkan QR |
| GET | `/notifications` | Akun terverifikasi; daftar notifikasi + tandai baca |
| GET | `/settings/notifications` | Akun terverifikasi; preferensi notifikasi (email/in-app per kategori) |
| GET | `/invitations/{token}` | Akun yang dituju undangan staff |
| GET | `/platform` | `super_admin` + audit `platform.admin.access` |
| GET | `/platform/businesses` | `super_admin`; kelola status usaha |
| GET | `/platform/categories` | `super_admin`; kelola kategori usaha |
| GET | `/platform/plans` | `super_admin`; kelola paket, kuota, dan fitur |
| GET | `/platform/subscriptions` | `super_admin`; daftar/filter langganan tenant |
| GET | `/platform/subscriptions/{subscription}` | `super_admin`; ubah paket/status, perpanjang, timeline |
| GET | `/platform/usage` | `super_admin`; pemakaian kuota seluruh tenant |
| GET | `/platform/operations` | `super_admin`; heartbeat scheduler/queue, job gagal, retensi |

Promosikan akun lokal menjadi super admin:

```powershell
php artisan memberku:promote-super-admin alamat@email.test
```

Kedaluwarsaan membership otomatis dijadwalkan harian pukul 00:05 (`memberku:expire-memberships`). Jalankan manual bila perlu:

```powershell
php artisan memberku:expire-memberships
```

Stamp kedaluwarsa dan rekonsiliasi wallet dijalankan manual atau terjadwal:

```powershell
php artisan memberku:expire-stamps
php artisan memberku:reconcile-loyalty-wallets
php artisan memberku:reconcile-loyalty-wallets --fix
```

Penukaran reward pending yang token QR-nya kedaluwarsa dijalankan otomatis tiap menit (`memberku:expire-redemptions`). Jalankan manual bila perlu:

```powershell
php artisan memberku:expire-redemptions
```

Siklus langganan (trial berakhir, past due, penangguhan) dijalankan harian pukul 00:30 (`memberku:process-subscriptions`). Heartbeat scheduler berjalan tiap menit:

```powershell
php artisan memberku:process-subscriptions
php artisan memberku:heartbeat
```

Queue worker juga mengirim heartbeat melalui job `RecordQueueHeartbeat` tiap menit. Detail alur ada di [`docs/PLATFORM_OPERATIONS.md`](docs/PLATFORM_OPERATIONS.md).

Rate limit auth: login 5 percobaan/menit per email+IP, registrasi 5/menit per IP, reset password 5/menit per IP, kirim ulang verifikasi 3/menit per akun.

## Test dan format

```powershell
php artisan test
vendor/bin/pint --test
```

Test menggunakan database MySQL `memberku_test` (diatur di `phpunit.xml`) agar unique constraint, foreign key, dan row lock teruji realistis.

## Struktur

```text
app/
├─ Domain/            # Identity, Tenant, Membership, Audit, dll. (lihat app/Domain/README.md)
├─ Http/              # controller, middleware
├─ Livewire/          # action/component Livewire
├─ Models/
├─ Policies/          # BusinessPolicy, BusinessUserPolicy, MembershipPolicy, LoyaltyProgramPolicy
├─ Providers/
resources/views/      # landing, dashboard, business, platform, auth (Volt), error pages
routes/               # web, auth, console
tests/Feature|Unit/   # PHPUnit; tests/Concerns berisi helper tenant
docs/                 # dokumentasi produk & teknis
```

## Catatan penting

- `docs/database_schema.sql` adalah baseline DDL MySQL 8 (referensi). Migration Laravel tetap sumber skema yang dieksekusi; baseline memerlukan review (composite tenant FK, CHECK saldo, lot expiry) seperti tercatat di `docs/TECHNICAL_DECISIONS.md`.
- Livewire dipin ke `^3.8.3` karena starter kit v1.0.1 belum kompatibel dengan default layout Livewire 4; versi ini juga menutup CVE-2026-81887.
- Phase 02 menambah tabel `customer_profiles`, `businesses`, `business_users`, dan `activity_logs`, serta kolom `users.phone`, `users.status`, dan `users.platform_role`.
- Phase 03 menambah tabel `business_categories` dan `business_invitations`, kolom pengaturan nomor member/branding pada `businesses`, serta UI onboarding, tim, dan area platform. Detail alur ada di [`docs/ONBOARDING.md`](docs/ONBOARDING.md).
- Phase 04 menambah tabel `memberships`, `membership_status_histories`, dan `membership_cards`, kolom `businesses.member_number_sequence`, serta UI join, daftar member, scan, dan kartu digital. Detail alur ada di [`docs/MEMBERSHIP.md`](docs/MEMBERSHIP.md).
- Phase 05 menambah tabel `loyalty_programs`, `loyalty_stamp_rules`, dan `loyalty_program_versions`, UI program loyalitas, serta `StampRuleEvaluator`. Perhitungan stamp belum terhubung ke transaksi; detail ada di [`docs/LOYALTY.md`](docs/LOYALTY.md).
- Phase 06 menambah tabel `transactions`, `transaction_items`, `loyalty_wallets`, `stamp_ledgers`, `stamp_lot_consumptions`, dan `idempotency_keys`, UI transaksi, wallet/member history, serta command expiry/reconciliation. Detail ada di [`docs/TRANSACTIONS.md`](docs/TRANSACTIONS.md).
- Phase 07 menambah tabel `loyalty_rewards`, `reward_redemptions`, dan `redemption_tokens`, kolom `businesses.redemption_number_sequence` serta `stamp_ledgers.redemption_id`, UI reward/penukaran/katalog customer, dan command kedaluwarsa penukaran. Detail ada di [`docs/REWARDS.md`](docs/REWARDS.md).
- Phase 08 menambah tabel `notifications` dan kolom `users.notification_preferences`, notifikasi in-app + email untuk event bisnis, preferensi per kategori, stamp progress/kedaluwarsa, dan PWA manifest. Detail ada di [`docs/NOTIFICATIONS.md`](docs/NOTIFICATIONS.md).
- Phase 09 menambah tabel `report_exports`, dashboard metrik, laporan/export CSV, import member, dan audit viewer. Detail ada di [`docs/REPORTING.md`](docs/REPORTING.md).
- Phase 10 menambah tabel `subscription_plans`, `business_subscriptions`, `subscription_events`, `subscription_usage_counters`, dan `platform_heartbeats`, middleware `subscription.active`/`plan.feature`, halaman billing tenant, serta halaman platform paket/langganan/pemakaian/operasional. Detail ada di [`docs/PLATFORM_OPERATIONS.md`](docs/PLATFORM_OPERATIONS.md).
- Billing masih manual dan provider-agnostic. Tidak ada API key atau webhook pembayaran di repo.
- Slug usaha unik global (termasuk soft-delete). Status usaha hanya dapat diubah super admin dan selalu diaudit.
- Undangan staff memakai token hash SHA-256, sekali pakai, berlaku 7 hari. Role `owner` tidak dapat diundang atau dinonaktifkan.
- Jangan commit `.env` atau kredensial. Gunakan `.env.example`.
- Jangan menjalankan `migrate:fresh`, `db:wipe`, atau operasi destruktif lain tanpa persetujuan.
- Service Windows `mysql` di environment ini berstatus *Stopped* meskipun server Laragon berjalan. Jangan `Start-Service mysql`; akan berpotensi bentrok port.

## Mulai dari mana

1. Baca `PRD.md` dan `AGENT.md`.
2. Baca `docs/TECHNICAL_DECISIONS.md`.
3. Ikuti `docs/PHASE_CHECKLIST.md`; kerjakan satu phase per instruksi.
