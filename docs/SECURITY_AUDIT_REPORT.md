# Security Audit Report — MEMBERKU (Phase 11)

**Tanggal Audit:** 15 Desember 2026
**Scope:** Seluruh aplikasi modular monolith Laravel 12 (`routes/`, `app/Domain/`, `app/Policies/`, `app/Http/Middleware/`, `config/`).

## 1. Ringkasan Eksekutif

- **Blocker Keamanan (Critical/High):** 0 ditemukan.
- **Dependency Audit:** `composer audit` (0 vulnerability advisories) dan `npm audit --omit=dev` (0 vulnerabilities).
- **Static Analysis:** PHPStan / Larastan Level 5 (`phpstan.neon`) lulus dengan **0 error**.

## 2. Area yang Diaudit

| Area | Kontrol yang Diterapkan | Status |
|---|---|---|
| **Routes & Middleware** | Seluruh route tenant berada di dalam `['auth', 'verified', 'business.context', 'subscription.active']`; route platform di dalam `['auth', 'verified', 'super.admin']`; route customer di dalam `['auth', 'verified']`. | Lulus |
| **Cross-Tenant / IDOR** | `BusinessContextResolver` memvalidasi membership aktif dari database (session hanya hint). Model tenant (`Membership`, `Transaction`, `LoyaltyProgram`, `LoyaltyReward`, `RewardRedemption`, `ReportExport`) divalidasi kepemilikan `business_id` di policy & service dan mengembalikan `403`/`404`. | Lulus |
| **Authorization & Mass Assignment** | Policy eksplisit untuk semua resource di `AppServiceProvider`. Tidak ada `Gate::before` untuk `super_admin`. Model memakai `$fillable` eksplisit. | Lulus |
| **XSS, CSRF & Security Headers** | Blade `{{ }}` escaping, CSRF token aktif pada web & Livewire, `SecurityHeaders` middleware (`X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, `CSP frame-ancestors 'none'`, `COOP: same-origin`, `HSTS` pada HTTPS). | Lulus |
| **Session & Cookie** | `SESSION_DRIVER=database`, `http_only=true`, `same_site=lax`, `secure=true` otomatis pada `APP_ENV=production`. | Lulus |
| **File Upload** | Validasi tipe/MIME & ukuran pada logo usaha, gambar reward (menolak SVG untuk mencegah stored XSS), dan import CSV (maks 2 MB, 1.000 baris). | Lulus |
| **QR Token, Rate Limit & Replay** | Token QR member & redemption disimpan sebagai hash SHA-256, one-time, TTL singkat, tenant-bound, dan tidak pernah dicatat ke `activity_logs`. Konfirmasi QR di Livewire dilindungi `RateLimitGuard`. | Lulus |
| **Ledger, Concurrency & Stock** | Kalkulasi stamp server-side (`StampRuleEvaluator`), `DB::transaction` + `lockForUpdate()`, `idempotency_keys`, `stamp_ledgers` append-only dengan proteksi model `updating`/`deleting`, check constraint saldo/stok non-negatif, dan `WalletReconciliationService`. | Lulus |
