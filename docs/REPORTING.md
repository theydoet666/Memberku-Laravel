# Reporting, Import/Export & Audit — MEMBERKU (Phase 09)

Dokumen ini merangkum modul pelaporan, export CSV terjadwal, import member CSV, rekonsiliasi wallet–ledger, dan audit log viewer pada Phase 09.

## 1. Analitik & Laporan (`ReportingService`)

- **Ringkasan Owner (`BusinessDashboardController` + `reports.index`)**:
  - Menghitung member aktif, member baru, transaksi selesai, transaksi void/refund, omzet transaksi selesai, stamp earned, redeemed/reset, expired, adjustment, reversal, serta status penukaran reward.
  - Seluruh batas tanggal dihitung berdasarkan **timezone usaha** (`businesses.timezone`, default `Asia/Jakarta`) lalu dikonversi ke UTC sebelum query ke database.
  - Filter yang didukung: rentang tanggal (`date_from`, `date_to`), `program_id`, `reward_id`, `staff_user_id`, dan `status`.
- **Laporan Reward & Stok**:
  - Menampilkan sisa stok (`stock_quantity - redeemed_quantity`), status reward, dan volume penukaran (`confirmed`, `fulfilled`, `cancelled`) pada periode terpilih.
- **Rekonsiliasi Wallet–Ledger**:
  - `WalletReconciliationService::inspectForBusiness($business)` memeriksa konsistensi `loyalty_wallets.balance_stamps` terhadap penjumlahan `stamp_ledgers.stamps_delta` khusus untuk tenant aktif.
- **Segmen Member (`membership.index`)**:
  - Mendukung filter segmen dasar (`all`, `active`, `with_stamps`, `no_transactions`, `new_30d`) dengan pagination.

## 2. Export CSV (`ReportExportService` & `GenerateReportExportJob`)

- **Jenis Export (`ReportExportType`)**: `members`, `transactions`, `redemptions`, `stamp_ledgers`.
- **Queued & Chunked**:
  - Request export menyimpan baris di `report_exports` (`pending`), mencatat audit `report.export_requested`, dan memicu `GenerateReportExportJob`.
  - Job memvalidasi ulang status usaha aktif, memproses data dengan `chunkById(500)`, menulis CSV ber-BOM UTF-8 ke storage privat (`storage/app/private/exports/{business_id}/...`), dan mencatat `report.export_completed`.
- **Keamanan & Minimasi PII**:
  - Wajib permission `report.export` (`owner` & `manager`).
  - Endpoint download (`business.reports.exports.download`) memvalidasi tenant context + `ReportExportPolicy::download` + kepemilikan `business_id`.
  - Pada export member, `email` dan `phone` dimasking (`al***@example.com`, `081******890`), serta seluruh sel CSV disanitasi terhadap *formula injection* (`=`, `+`, `-`, `@`, `\t`, `\r`).

## 3. Import Member CSV (`MemberImportService`)

- **Dry-Run Preview**:
  - Wajib `permission: membership.manage` dan usaha berstatus `active`.
  - Mengunggah CSV (maks 2 MB, maks 1.000 baris) dengan kolom `email`, `phone`, atau `identifier`.
  - Menampilkan pratinjau status per baris (`valid`, `duplicate`, `error`) tanpa menulis ke database.
- **Eksekusi Idempoten**:
  - Hanya mendaftarkan akun user yang sudah terdaftar melalui `MembershipService::join(..., MembershipSource::Import)` sehingga duplikasi di dalam file maupun member yang sudah terdaftar otomatis dilewati.
  - Mengembalikan ringkasan dan laporan baris yang gagal/dilewati, serta mencatat audit `membership.imported` tanpa PII.

## 4. Audit Log Viewer (`AuditQueryService`)

- **Tenant Audit (`/app/{business}/audit`)**: Wajib `Permission::AuditView` (`owner` & `manager`; `staff` ditolak 403). Query selalu dibatasi `business_id` tenant aktif dan bersifat hanya-baca (*append-only*).
- **Platform Audit (`/platform/audit`)**: Khusus `super_admin` melalui middleware `super.admin`.
