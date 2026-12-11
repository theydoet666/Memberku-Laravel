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
| 01 | Project Foundation | Belum dimulai |
| 02 | Identity, Authentication & Authorization | Belum dimulai |
| 03 | Tenant & Super Admin | Belum dimulai |
| 04 | Customer & Membership | Belum dimulai |
| 05 | Loyalty Program & Stamp Rules | Belum dimulai |
| 06 | Transactions & Stamp Engine | Belum dimulai |
| 07 | Rewards & Redemption | Belum dimulai |
| 08 | Customer Experience & Notifications | Belum dimulai |
| 09 | Reports, Import/Export & Audit | Belum dimulai |
| 10 | SaaS Subscription & Platform Operations | Belum dimulai |
| 11 | Security Hardening & Production Launch | Belum dimulai |

---

## Phase 01 — Project Foundation (preview, belum dieksekusi)

- [ ] Install Laravel 12 + Livewire starter kit tanpa menimpa dokumen
- [ ] Buat database `memberku` + `memberku_test` dan user aplikasi
- [ ] `.env.example` aman, timezone UTC, locale `id`
- [ ] Layout responsive, landing, error pages, `/up`
- [ ] Pint + PHPUnit + smoke test
- [ ] README instalasi lokal
- [ ] Struktur folder domain
