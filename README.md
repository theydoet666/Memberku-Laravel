# MEMBERKU

Platform **Membership & Loyalty Multi-Usaha** (SaaS multi-tenant) berbasis Laravel + MySQL, dengan UI Blade/Livewire + Tailwind.

> Status: **Phase 01 — Project Foundation selesai.** Fitur membership/loyalty belum diimplementasikan; dimulai pada Phase 02.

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

## Test dan format

```powershell
php artisan test
vendor/bin/pint --test
```

Test menggunakan database MySQL `memberku_test` (diatur di `phpunit.xml`) agar unique constraint, foreign key, dan row lock teruji realistis.

## Struktur

```text
app/
├─ Domain/            # batas domain modular monolith (lihat app/Domain/README.md)
├─ Http/              # controller, request, middleware
├─ Livewire/          # action/component Livewire
├─ Models/
├─ Providers/
resources/views/      # landing, dashboard, auth (Volt), error pages
routes/               # web, auth, console
tests/Feature|Unit/   # PHPUnit
docs/                 # dokumentasi produk & teknis
```

## Catatan penting

- `docs/database_schema.sql` adalah baseline DDL MySQL 8 (referensi). Migration Laravel tetap sumber skema yang dieksekusi; baseline memerlukan review (composite tenant FK, CHECK saldo, lot expiry) seperti tercatat di `docs/TECHNICAL_DECISIONS.md`.
- Livewire dipin ke `^3.8.3` karena starter kit v1.0.1 belum kompatibel dengan default layout Livewire 4; versi ini juga menutup CVE-2026-81887.
- Jangan commit `.env` atau kredensial. Gunakan `.env.example`.
- Jangan menjalankan `migrate:fresh`, `db:wipe`, atau operasi destruktif lain tanpa persetujuan.
- Service Windows `mysql` di environment ini berstatus *Stopped* meskipun server Laragon berjalan. Jangan `Start-Service mysql`; akan berpotensi bentrok port.

## Mulai dari mana

1. Baca `PRD.md` dan `AGENT.md`.
2. Baca `docs/TECHNICAL_DECISIONS.md`.
3. Ikuti `docs/PHASE_CHECKLIST.md`; kerjakan satu phase per instruksi.
