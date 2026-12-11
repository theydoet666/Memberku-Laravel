# Roadmap Implementasi MEMBERKU

## Aturan pelaksanaan
- Satu phase per instruksi.
- Jangan lanjut otomatis ke phase berikutnya.
- Setiap phase wajib menyertakan tests dan laporan.
- Baseline dokumen ini menjadi acceptance reference.

## Phase 00 — Repository & Environment Audit
**Tujuan:** memahami environment sebelum membuat perubahan.
- Periksa OS, PHP, Composer, Node, database, Git, repository.
- Tentukan Laravel starter kit dan versi yang kompatibel.
- Buat `TECHNICAL_DECISIONS.md`.
- Jangan implementasi fitur bisnis.

**Exit:** environment report, versi stack disepakati, repo bersih/terpetakan.

## Phase 01 — Project Foundation
- Buat/siapkan Laravel project.
- Konfigurasi MySQL, `.env.example`, timezone UTC, locale id.
- Pasang UI starter kit yang disepakati.
- Setup Pint, test runner, struktur folder domain.
- Health check, landing placeholder, error pages.
- CI dasar bila repository mendukung.

**Exit:** app berjalan, migration default sukses, test dasar lulus.

## Phase 02 — Identity, Authentication & Authorization
- Auth, email verification, password reset.
- Role platform dan tenant.
- Policies, middleware, business context.
- `users`, `customer_profiles`, `business_users`.
- Tests IDOR dan role matrix.

**Exit:** role dan auth teruji; tidak ada akses tanpa izin.

## Phase 03 — Tenant & Super Admin
- CRUD usaha, kategori, status.
- Owner onboarding.
- Business settings, slug, timezone, currency, member number config.
- Invite/manage staff.
- Dashboard Super Admin dan Owner dasar.

**Exit:** tenant terisolasi dan onboarding berjalan.

## Phase 04 — Customer & Membership
- Customer profile.
- Registrasi/join membership oleh konsumen atau staff.
- Nomor member per usaha.
- Status membership dan histori.
- Kartu digital dan QR identitas.
- Customer dashboard daftar membership.

**Exit:** satu customer dapat bergabung ke banyak usaha; tidak bisa duplikat pada usaha yang sama.

## Phase 05 — Loyalty Program & Stamp Rules
- CRUD loyalty program.
- Aturan per transaksi, nominal, item, bonus manual.
- Mode reset/deduct.
- Masa berlaku stamp.
- Preview kartu stamp.
- Validasi konfigurasi dan versioning rule.

**Exit:** owner dapat membuat dan mengaktifkan program yang valid; rule engine unit-tested.

## Phase 06 — Transactions & Stamp Engine
- Pencatatan transaksi dan item.
- Kalkulasi stamp server-side.
- Wallet dan immutable ledger.
- Idempotency, locking, void/refund reversal.
- Riwayat transaksi dan stamp konsumen.

**Exit:** tidak ada double earn; saldo dan ledger konsisten; cross-tenant tests lulus.

## Phase 07 — Rewards & Redemption
- CRUD reward, biaya stamp, stok, limit, masa berlaku.
- Staff-assisted redemption.
- QR request token, scan, confirm, expiry.
- Deduct/reset policy.
- Cancel/reversal dan audit.
- Concurrency tests.

**Exit:** redemption tidak dapat double spend atau double fulfill.

## Phase 08 — Customer Experience & Notifications
- Dashboard konsumen final.
- Membership detail, stamp card, reward catalog.
- QR member dan QR redemption.
- In-app/email notifications.
- Responsive/PWA baseline dan accessibility review.

**Exit:** alur konsumen end-to-end dapat dipakai pada mobile.

## Phase 09 — Reports, Import/Export & Audit
- Dashboard analitik owner.
- Filter periode, member, program, reward.
- CSV/XLSX export.
- Audit log viewer.
- Reconciliation command wallet-ledger.
- Operational reports.

**Exit:** angka laporan dapat direkonsiliasi dengan data sumber.

## Phase 10 — SaaS Subscription & Platform Operations
- Paket SaaS dan batas fitur/kuota.
- Trial, active, past_due, suspended.
- Billing integration setelah provider dipilih.
- Usage metering.
- Platform email, backup, monitoring, queue dashboard.
- Tenant lifecycle.

**Exit:** tenant dapat dikelola sesuai paket dan status billing.

## Phase 11 — Hardening & Production Launch
- Security review dan dependency audit.
- Load test sesuai target.
- Backup/restore drill.
- Queue, scheduler, logs, alert.
- Privacy policy, terms, retention.
- UAT, bug fixing, deployment runbook.
- Production smoke test.

**Exit:** checklist release ditandatangani, rollback plan tersedia.

## Global Definition of Done
- Tests relevan lulus.
- Tenant isolation diuji.
- Tidak ada secret di repo.
- UI responsive.
- Validasi server-side.
- Dokumentasi diperbarui.
- Hasil test aktual dilaporkan.
