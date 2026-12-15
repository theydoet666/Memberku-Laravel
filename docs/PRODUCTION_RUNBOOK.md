# Production Deployment Runbook, Rollback & Incident Response — MEMBERKU

Dokumen operasional peluncuran produksi. Lihat juga [STAGING_DEPLOYMENT.md](STAGING_DEPLOYMENT.md) dan [BACKUP_RESTORE.md](BACKUP_RESTORE.md).

## 1. Prasyarat Produksi
- PHP 8.3+ (`pdo_mysql`, `mbstring`, `openssl`, `bcmath`, `intl`, `gd`, `zip`), MySQL 8.0+, Nginx/Apache, Supervisor/systemd untuk queue worker, dan cron untuk Laravel scheduler.
- Variabel `.env` produksi wajib:
  - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`
  - `SECURITY_FORCE_HTTPS=true`, `SESSION_SECURE_COOKIE=true`, `TRUSTED_PROXIES=<IP/CIDR proxy>`
  - `QUEUE_CONNECTION=database` (atau Redis), `CACHE_STORE=database`, `SESSION_DRIVER=database`

## 2. Deployment Runbook (Zero-Downtime / Maintenance Window)
1. **Backup Pra-Deploy:** Ambil dump MySQL (`mysqldump --single-transaction`) dan simpan di lokasi aman.
2. **Aktifkan Maintenance Mode:** `php artisan down --retry=60`
3. **Pull & Build:**
   ```bash
   git pull --ff-only origin main
   composer install --no-dev --optimize-autoloader --no-interaction
   npm ci && npm run build
   ```
4. **Migrasi & Cache:**
   ```bash
   php artisan migrate --force
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   php artisan event:cache
   ```
5. **Restart Worker & Scheduler:** `php artisan queue:restart` (Supervisor auto-restart).
6. **Nonaktifkan Maintenance Mode:** `php artisan up`
7. **Production Smoke Test:**
   - `GET /up` → `200 OK`
   - Verifikasi security headers (`X-Frame-Options: DENY`, `Strict-Transport-Security`)
   - Jalankan `php artisan memberku:check-platform-health` dan `php artisan memberku:reconcile-loyalty-wallets`

## 3. Monitoring & Alerting
- Scheduler menjalankan `memberku:heartbeat` dan `RecordQueueHeartbeat` setiap menit, serta `memberku:check-platform-health` setiap 5 menit.
- `memberku:check-platform-health` mencatat log `platform.health.alert` apabila heartbeat scheduler/queue basi, terdapat failed jobs, atau ditemukan selisih wallet–ledger.
- Hubungkan log channel `stack` / `stderr` ke agregator log / alerting (Slack/Email/PagerDuty) pada level `warning` ke atas.

## 4. Rollback Plan
1. `php artisan down`
2. Kembalikan kode ke tag/commit rilis sebelumnya (`git checkout <previous-tag>`), jalankan `composer install --no-dev --optimize-autoloader`, dan rebuild cache (`optimize:clear` lalu `config:cache`).
3. Jika migrasi baru bermasalah dan belum ada data produksi baru: jalankan `php artisan migrate:rollback --step=1 --force` **atau** restore dari backup pra-deploy sesuai [BACKUP_RESTORE.md](BACKUP_RESTORE.md).
4. `php artisan queue:restart && php artisan up`

## 5. Incident Response Singkat
- **Severity 1 (Kebocoran Lintas Tenant / Auth Bypass / Ledger Drift):** Aktifkan maintenance mode, isolasi endpoint/tenant terdampak, periksa `activity_logs` dan `memberku:reconcile-loyalty-wallets`, rotasi `APP_KEY` / sesi bila diperlukan, buat post-mortem.
- **Severity 2 (Queue Macet / Email Gagal / Scheduler Mati):** Periksa `php artisan memberku:check-platform-health`, `failed_jobs`, dan restart worker Supervisor.

## 6. Load Test Baseline
- Jalankan `php artisan test tests/Feature/Production/LoadAndConcurrencySmokeTest.php` sebagai baseline integritas batch (30 transaksi, 60 stamp earned, 10 redemption, 0 mismatch).
- Sebelum launch trafik tinggi, jalankan load test HTTP (mis. `k6` / `wrk`) pada environment staging untuk endpoint `/dashboard`, `/app/{business}/transactions/create`, dan `/app/{business}/redemptions` dengan target p95 < 500 ms.

## 7. Release Sign-Off Checklist
- [ ] `php artisan test` lulus 100%
- [ ] `php vendor/bin/phpstan analyse` lulus 0 error
- [ ] `php vendor/bin/pint --test` lulus
- [ ] `composer audit` & `npm audit --omit=dev` 0 vulnerability
- [ ] Backup & restore drill terverifikasi
- [ ] UAT 4 skenario bisnis disetujui
- [ ] Rollback plan & kontak on-call tersedia
