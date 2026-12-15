# Staging Deployment — MEMBERKU

Panduan men-deploy aplikasi ke lingkungan staging. Staging harus memakai database dan kredensial terpisah dari produksi.

## 1. Prasyarat server

- PHP 8.3+ dengan ekstensi `pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `intl`, `gd`, `zip`.
- Composer 2 dan Node.js 22+ (build aset dapat dilakukan di CI).
- MySQL 8.0+ (development memakai 8.4.3) dengan database `memberku_staging`.
- Web server (Nginx/Apache) dengan document root ke `public/`.
- Akses cron atau systemd timer untuk scheduler.
- Supervisor/systemd untuk queue worker.

## 2. Variabel lingkungan penting

Salin `.env.example` lalu isi melalui manajer secret:

```dotenv
APP_ENV=staging
APP_DEBUG=false
APP_URL=https://staging.contoh.test
APP_KEY=base64:...

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=memberku_staging
DB_USERNAME=memberku_staging
DB_PASSWORD=...

CACHE_STORE=database
QUEUE_CONNECTION=database
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@contoh.test

PLATFORM_DEFAULT_PLAN=starter
PLATFORM_PAST_DUE_GRACE_DAYS=7
PLATFORM_DATA_RETENTION_DAYS=365
```

Jangan pernah commit `.env` atau menaruh API key/DB password di dokumen/chat.

## 3. Langkah deploy

```bash
# 1. Ambil kode release
git fetch --tags
git checkout <tag-release>

# 2. Dependency produksi
composer install --no-dev --prefer-dist --optimize-autoloader

# 3. Build aset
npm ci
npm run build

# 4. Migration (backup database terlebih dahulu)
php artisan migrate --force

# 5. Cache konfigurasi
php artisan config:cache
php artisan route:cache
php artisan view:cache

# 6. Storage link bila belum ada
php artisan storage:link
```

`php artisan migrate --force` hanya menambah skema. **Jangan** menjalankan `migrate:fresh`, `db:wipe`, atau `migrate:rollback` di staging tanpa backup dan persetujuan.

## 4. Scheduler & queue

Scheduler (cron tiap menit):

```cron
* * * * * cd /var/www/memberku && php artisan schedule:run >> /dev/null 2>&1
```

Queue worker (Supervisor):

```ini
[program:memberku-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/memberku/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/memberku/storage/logs/worker.log
stopwaitsecs=3600
```

Verifikasi pada `/platform/operations`:

- Heartbeat **Scheduler** berstatus berjalan.
- Heartbeat **Queue worker** berstatus berjalan.
- Tidak ada job gagal yang menumpuk.

## 5. Akun & data awal

Promosikan akun operator menjadi super admin:

```bash
php artisan memberku:promote-super-admin operator@contoh.test
```

Seed paket langganan dijalankan oleh migration. Bila database staging sudah ada sebelum Phase 10, migration backfill memberi langganan `active` pada tenant lama.

## 6. Smoke test staging

1. `GET /up` mengembalikan 200.
2. Registrasi, verifikasi email, login, logout.
3. Buat usaha, selesaikan onboarding, minta aktivasi Super Admin.
4. Super Admin membuka `/platform`, `/platform/plans`, `/platform/subscriptions`, `/platform/usage`, `/platform/operations`.
5. Owner membuka `/app/{business}/billing` dan melihat paket, kuota, serta status.
6. Buat program loyalitas, transaksi, reward, dan penukaran pada paket default.
7. Verifikasi email notifikasi keluar melalui SMTP staging (bukan produksi).
8. Jalankan manual:
   ```bash
   php artisan memberku:process-subscriptions
   php artisan memberku:reconcile-loyalty-wallets
   php artisan memberku:heartbeat
   ```

## 7. Rollback

1. Aktifkan maintenance mode: `php artisan down`.
2. Kembalikan kode ke tag sebelumnya.
3. Jika migration terbaru tidak kompatibel ke belakang, restore backup database yang diambil sebelum deploy.
4. `composer install --no-dev --prefer-dist --optimize-autoloader`.
5. `php artisan optimize:clear` lalu cache ulang.
6. `php artisan up` dan jalankan smoke test.

Catat setiap deploy/rollback: waktu, tag, operator, dan hasil smoke test.

## 8. Checklist sebelum promosi ke produksi

- [ ] Seluruh test suite lulus pada commit yang sama.
- [ ] `vendor/bin/pint --test` lulus.
- [ ] `npm run build` sukses tanpa error.
- [ ] Backup staging dan produksi tersedia serta terverifikasi.
- [ ] Staging memakai kredensial dan mailer terpisah.
- [ ] `APP_DEBUG=false` dan `APP_ENV` benar.
- [ ] Scheduler dan queue worker berjalan.
- [ ] Smoke test staging selesai tanpa blocker.
- [ ] Runbook backup/restore (`docs/BACKUP_RESTORE.md`) sudah diuji.
