# Backup & Restore Runbook — MEMBERKU

Dokumen ini adalah prosedur operasional backup, verifikasi, dan restore. Ini bukan fitur aplikasi; eksekusi dilakukan oleh operator platform.

## 1. Cakupan

| Komponen | Metode | Catatan |
|---|---|---|
| Database MySQL | `mysqldump` logis + binlog (jika tersedia) | Sumber kebenaran data tenant |
| File upload publik | Salinan direktori `storage/app/public` (atau object storage) | Logo usaha, gambar reward |
| File export sementara | Direktori export report | Boleh tidak dibackup; dapat dibuat ulang |
| Konfigurasi aplikasi | `.env` dan `config/` di manajer secret | Jangan simpan di repo |
| Kode aplikasi | Git tag/release | Reproducible deploy |

## 2. Retensi

- Backup harian disimpan minimal `PLATFORM_BACKUP_RETENTION_DAYS` (default 14 hari).
- Backup mingguan disimpan minimal 8 minggu.
- Backup bulanan disimpan minimal 12 bulan untuk kebutuhan audit.
- Data tenant yang berhenti berlangganan dipertahankan sesuai `PLATFORM_DATA_RETENTION_DAYS` (default 365 hari) sebelum dihapus permanen.
- Retensi dapat diperpanjang untuk kebutuhan hukum; jangan menghapus backup secara manual tanpa persetujuan.

## 3. Jadwal yang disarankan

| Waktu | Aksi |
|---|---|
| Harian 01:00 | `mysqldump --single-transaction` + salin file upload |
| Harian 01:30 | Verifikasi ukuran file dan checksum |
| Mingguan | Uji restore ke database staging |
| Bulanan | Arsipkan backup bulanan + catat lokasi |

## 4. Backup database

Gunakan opsi `--single-transaction` agar InnoDB konsisten tanpa mengunci tabel lama. Ganti placeholder kredensial melalui variabel lingkungan atau file opsi MySQL, jangan menulis password pada riwayat shell.

```powershell
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
mysqldump --single-transaction --routines --triggers --events `
  --default-character-set=utf8mb4 `
  --host=127.0.0.1 --user=memberku --password `
  memberku > "backup\memberku-$stamp.sql"
```

Verifikasi:

```powershell
Get-Item "backup\memberku-$stamp.sql" | Select-Object Name, Length, LastWriteTime
Get-FileHash "backup\memberku-$stamp.sql" -Algorithm SHA256
```

Simpan checksum bersama file backup. Backup yang gagal atau berukuran tidak wajar harus dianggap tidak valid.

## 5. Backup file upload

```powershell
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
Compress-Archive -Path "storage\app\public\*" -DestinationPath "backup\uploads-$stamp.zip"
```

Jika memakai object storage, gunakan versioning/replication dari penyedia dan catat titik konsistensi waktunya.

## 6. Restore database (runbook)

> Lakukan hanya di lingkungan yang disetujui. Jangan restore ke database produksi yang sedang melayani trafik tanpa jendela maintenance.

1. **Hentikan trafik aplikasi** (maintenance mode atau lepas dari load balancer).
2. **Backup kondisi saat ini** sebelum menimpa apa pun:
   ```powershell
   php artisan down
   mysqldump --single-transaction --host=127.0.0.1 --user=memberku --password memberku > "backup\pre-restore-$(Get-Date -Format 'yyyyMMdd-HHmmss').sql"
   ```
3. **Siapkan database target kosong** (staging atau produksi yang sudah diputus):
   ```sql
   CREATE DATABASE memberku_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
   ```
4. **Restore dump:**
   ```powershell
   mysql --host=127.0.0.1 --user=memberku --password memberku_restore < "backup\memberku-YYYYmmdd-HHmmss.sql"
   ```
5. **Restore file upload** ke `storage/app/public` (atau bucket yang sesuai).
6. **Jalankan migration yang belum diterapkan** (restore dump lama dapat tertinggal):
   ```powershell
   php artisan migrate --force
   ```
7. **Bersihkan cache konfigurasi/route/view** dan bangun ulang:
   ```powershell
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   ```
8. **Verifikasi** (lihat bagian 8), lalu `php artisan up`.
9. Catat waktu restore, sumber backup, dan hasil verifikasi pada log operasional.

## 7. Restore skenario bencana total

1. Siapkan server baru dengan versi PHP, ekstensi, MySQL, dan Node yang sama.
2. Deploy kode dari tag release terakhir.
3. Pulihkan `.env` dari manajer secret; jangan menyalin dari chat/email.
4. Restore database dan file upload.
5. Jalankan `php artisan migrate --force`.
6. Jalankan `php artisan optimize:clear` lalu cache ulang.
7. Pastikan scheduler (`php artisan schedule:work` / cron) dan queue worker aktif.
8. Jalankan smoke test dan verifikasi heartbeat pada `/platform/operations`.

## 8. Verifikasi setelah restore

- `php artisan about` menunjukkan environment dan versi yang benar.
- Login Super Admin berhasil dan `/platform` menampilkan jumlah tenant yang wajar.
- Cek integritas inti:
  ```powershell
  php artisan memberku:reconcile-loyalty-wallets
  ```
- Cek tabel kunci: `businesses`, `business_users`, `memberships`, `transactions`, `stamp_ledgers`, `business_subscriptions`.
- Bandingkan jumlah baris tabel utama dengan sumber backup.
- Buka beberapa tenant dan pastikan data member/transaksi tampil.
- Pastikan tidak ada job gagal menumpuk pada `/platform/operations`.

## 9. Uji restore berkala

- Minimal sekali per bulan, restore backup terbaru ke database staging.
- Jalankan test suite pada staging hasil restore bila memungkinkan.
- Catat waktu restore (RTO) dan titik data terakhir (RPO) yang berhasil dicapai.
- Perbarui runbook ini bila menemukan langkah yang kurang.

## 10. Penghapusan data tenant

Setelah masa retensi berakhir dan persetujuan diperoleh:

1. Ekspor ringkasan yang diwajibkan kebijakan (jika ada).
2. Hapus data tenant sesuai urutan foreign key atau gunakan mekanisme cascade yang sudah dirancang.
3. Pastikan backup yang memuat data tersebut ikut kedaluwarsa sesuai retensi.
4. Catat penghapusan pada log operasional tanpa menyimpan PII berlebih.

Jangan menghapus audit trail yang masih dalam masa retensi kecuali diwajibkan hukum.
