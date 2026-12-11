# Environment Report — MEMBERKU

**Phase:** 00 — Repository & Environment Audit  
**Tanggal pemeriksaan:** 11 Desember 2026  
**Lokasi workspace:** `C:\laragon\www\Memberku-Laravel`  
**Status:** Laporan aktual (semua nilai di bawah berasal dari command yang dijalankan pada sesi ini)

---

## 1. Ringkasan

| Area | Hasil | Status |
|---|---|---|
| Workspace | Blueprint-only (dokumen), belum ada aplikasi Laravel | Sesuai fase |
| Git | Repo diinisialisasi pada Phase 00, branch `main` | OK |
| PHP | 8.3.33 CLI (ZTS, VC++ 2019 x64) | Memenuhi Laravel 12 |
| Composer | 2.7.7 | OK |
| Node/npm | 24.18.0 / 11.16.0 | OK untuk Vite/Tailwind |
| MySQL | 8.4.3, server berjalan di `127.0.0.1:3306` | OK (melebihi minimum 8.0) |
| Ekstensi PHP kritis | Lengkap | OK |
| Disk C: | 10.4 GB free | Cukup, terbatas |
| `database_schema.sql` | Ada di `docs/database_schema.sql` (19.496 byte) | OK, perlu review migrasi |

---

## 2. Workspace

Isi workspace setelah deliverable Phase 00:

```text
C:\laragon\www\Memberku-Laravel
├─ PRD.md
├─ AGENT.md
├─ README.md
└─ docs\
   ├─ DATABASE.md
   ├─ database_schema.sql   ← baseline DDL MySQL 8 (413 baris)
   ├─ ERD.md
   ├─ PHASE_CHECKLIST.md
   ├─ PROMPTS_OPENCODE.md
   ├─ ROADMAP.md
   ├─ ENVIRONMENT_REPORT.md
   └─ TECHNICAL_DECISIONS.md
```

Tidak ditemukan pada kondisi awal (sebelum Phase 00):

- `composer.json`, `artisan`, `app/`, `routes/`, `database/migrations/`
- `.env` atau `.env.example`
- Direktori `.git`

Dibuat selama Phase 00:

- `.git/` (`git init -b main`) dan `.gitignore`
- `docs/ENVIRONMENT_REPORT.md`
- `docs/TECHNICAL_DECISIONS.md`
- `docs/PHASE_CHECKLIST.md`
- `README.md` diperbarui

---

## 3. Runtime

### 3.1 PHP

```text
PHP 8.3.33 (cli) (built: Jul 28 2026 18:10:28) (ZTS Visual C++ 2019 x64)
```

- `php.ini`: `C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.ini`
- `date.timezone = UTC`
- `memory_limit = 512M`
- `upload_max_filesize = 2G`, `post_max_size = 2G`
- `default_charset = UTF-8`
- OpenSSL 3.0.21, ICU 72.1, `pcre.jit=1`

Ekstensi yang terverifikasi tersedia (`php -m`):

```text
bcmath, ctype, curl, fileinfo, gd, intl, json, libxml, mbstring,
mysqli, openssl, pdo_mysql, SimpleXML, tokenizer, xml,
xmlreader, xmlwriter, zip
```

Tidak ada ekstensi wajib Laravel yang hilang.

### 3.2 Composer & Node

```text
Composer version 2.7.7 2024-06-10
Node v24.18.0
npm 11.16.0
Composer cache: C:/Users/lenovo/AppData/Local/Composer
npm registry: https://registry.npmjs.org/
```

Laravel Installer global tidak tersedia; instalasi project akan memakai `composer create-project`.

### 3.3 Git

```text
git version 2.55.0.windows.3
core.autocrlf = (unset)
user.name  = theydoet
user.email = sumbrag@gmail.com
```

Repo diinisialisasi Phase 00: `git init -b main`.

---

## 4. MySQL

| Item | Nilai aktual |
|---|---|
| Versi | 8.4.3 (MySQL Community Server - GPL) |
| Binary | `C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysql.exe` |
| Proses | `mysqld.exe` PID 19948, listen `127.0.0.1:3306` |
| Windows service `mysql` | **Stopped** (server dijalankan langsung oleh Laragon) |
| Datadir | `C:\laragon\data\mysql-8.4\` |
| Charset server | `utf8mb4` |
| Collation server | `utf8mb4_0900_ai_ci` |
| `sql_mode` | `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION` |
| `session.time_zone` | `SYSTEM` (akan dipaksa `+00:00` dari koneksi Laravel) |
| Kredensial lokal | `root` tanpa password pada `127.0.0.1` (lokal saja) |

Database yang sudah ada (tidak terkait MEMBERKU):

```text
bank_sampah_baa, banksampah_testing, information_schema, mysql,
performance_schema, siabdes_belega, simiwa, sipenda_belega,
sorga, sorga_test, sys, webgis_belega
```

`memberku` dan `memberku_test` **belum dibuat**. Pembuatan database dan user aplikasi dilakukan pada Phase 01.

### Peringatan operasional

- Windows service `mysql` berstatus *Stopped* meskipun port 3306 aktif. **Jangan** menjalankan `Start-Service mysql`; akan berpotensi bentrok port dengan `mysqld` milik Laragon.
- Laragon di luar scope agent; jangan mengubah konfigurasi global Laragon/MySQL.

---

## 5. Verifikasi Stack (Packagist)

| Package | Versi terbaru | Constraint PHP | Catatan |
|---|---|---|---|
| `laravel/framework` | v13.46.0 | `^8.3` | Kompatibel dengan PHP 8.3.33 |
| `laravel/framework` | v12.77.0 | `^8.2` | Baseline yang dipilih |
| `laravel/livewire-starter-kit` | v1.0.1 | `^8.2`, `laravel/framework ^12.0` | **Tidak mendukung Laravel 13** |

Keputusan: **Laravel 12.77.x** agar dapat memakai starter kit resmi tanpa fork. Detail di `docs/TECHNICAL_DECISIONS.md`.

---

## 6. Gap dan Blocker

| # | Temuan | Dampak | Rekomendasi |
|---|---|---|---|
| 1 | `database_schema.sql` berada di `docs/`, bukan root/`database/` | README/PROMPTS merujuk path root; migration belum ada | Salin baseline ke `database/schema.sql` saat Phase 01 (referensi saja); migration tetap sumber eksekusi |
| 2 | Baseline belum menegakkan tenant consistency lewat composite FK | FK hanya menjamin keberadaan row, bukan `business_id` yang sama | Validasi tenant-aware di service + test; pertimbangkan unique `(business_id, id)` dan composite FK saat migration |
| 3 | Belum ada tabel kategori usaha; `businesses.category` berupa VARCHAR | PRD Phase 03 meminta CRUD kategori | Putuskan Phase 03: tabel `business_categories` + FK, atau enum terkontrol |
| 4 | Belum ada mekanisme token undangan staff | `business_users.status=invited` tanpa token/expiry | Phase 03: signed URL atau tabel `business_invitations` |
| 5 | Expiry stamp per lot belum punya sisa per lot | Ledger earn menyimpan `expires_at`, tetapi deduct+expiry butuh remaining per lot | Ajukan desain `stamp_lot_consumptions`/`remaining` sebelum Phase 06 |
| 6 | Path dokumen tidak konsisten (`docs/` vs root pada PROMPTS) | Referensi prompt bisa salah path | Dokumentasi dinormalisasi: dokumen tetap di `docs/`, README menunjuk path aktual |
| 7 | Disk C: 10.4 GB | `vendor` + `node_modules` + build berpotensi menghabiskan ruang | Pantau saat Phase 01; bersihkan cache Composer/npm bila perlu |
| 8 | Service MySQL ganda | Risiko konflik port | Gunakan server Laragon yang sudah berjalan; jangan start service |
| 9 | Flux UI Pro tidak tersedia | Komponen Pro tidak boleh dipakai | Gunakan Flux free tier saja |
| 10 | Belum ada remote Git | CI belum bisa dijalankan dari platform | Siapkan workflow file Phase 01; hubungkan remote atas persetujuan |

---

## 7. Kesiapan Phase 01

Prasyarat yang sudah terpenuhi:

- PHP + ekstensi + Composer siap.
- MySQL 8.4.3 berjalan dengan strict mode dan `utf8mb4`.
- Node/npm siap untuk Vite + Tailwind.
- Git repo aktif, identitas commit tersedia.

Prasyarat yang harus dilakukan di Phase 01:

- Membuat database `memberku` dan `memberku_test`.
- Membuat user MySQL aplikasi (least privilege) — kredensial hanya di `.env` lokal.
- Install starter kit di direktori sementara lalu gabungkan tanpa menimpa `docs/`.
- Menyusun `.env.example` tanpa secret.
