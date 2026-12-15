# ERD — MEMBERKU

```mermaid
erDiagram
    USERS ||--o| CUSTOMER_PROFILES : owns
    USERS ||--o{ BUSINESS_USERS : assigned
    BUSINESS_CATEGORIES ||--o{ BUSINESSES : groups
    BUSINESSES ||--o{ BUSINESS_USERS : has
    BUSINESSES ||--o{ BUSINESS_INVITATIONS : invites
    USERS ||--o{ BUSINESS_INVITATIONS : sends
    BUSINESSES ||--|| BUSINESS_SETTINGS : configures
    BUSINESSES ||--o{ MEMBERSHIPS : owns
    USERS ||--o{ MEMBERSHIPS : joins
    MEMBERSHIPS ||--o{ MEMBERSHIP_STATUS_HISTORIES : changes
    MEMBERSHIPS ||--o| MEMBERSHIP_CARDS : has
    BUSINESSES ||--o{ LOYALTY_PROGRAMS : creates
    LOYALTY_PROGRAMS ||--o{ LOYALTY_STAMP_RULES : defines
    LOYALTY_PROGRAMS ||--o{ LOYALTY_PROGRAM_VERSIONS : snapshots
    MEMBERSHIPS ||--o{ LOYALTY_WALLETS : has
    LOYALTY_PROGRAMS ||--o{ LOYALTY_WALLETS : tracks
    LOYALTY_WALLETS ||--o{ STAMP_LEDGERS : records
    BUSINESSES ||--o{ TRANSACTIONS : records
    MEMBERSHIPS ||--o{ TRANSACTIONS : makes
    TRANSACTIONS ||--o{ TRANSACTION_ITEMS : contains
    TRANSACTIONS ||--o{ STAMP_LEDGERS : earns
    STAMP_LEDGERS ||--o{ STAMP_LOT_CONSUMPTIONS : consumed_lot
    STAMP_LEDGERS ||--o{ STAMP_LOT_CONSUMPTIONS : consuming_entry
    BUSINESSES ||--o{ IDEMPOTENCY_KEYS : scopes
    LOYALTY_PROGRAMS ||--o{ LOYALTY_REWARDS : offers
    BUSINESSES ||--o{ LOYALTY_REWARDS : catalogs
    MEMBERSHIPS ||--o{ REWARD_REDEMPTIONS : redeems
    LOYALTY_REWARDS ||--o{ REWARD_REDEMPTIONS : selected
    LOYALTY_PROGRAMS ||--o{ REWARD_REDEMPTIONS : tracks
    LOYALTY_WALLETS ||--o{ REWARD_REDEMPTIONS : charges
    REWARD_REDEMPTIONS ||--o| REDEMPTION_TOKENS : validates
    REWARD_REDEMPTIONS ||--o{ STAMP_LEDGERS : links
    USERS ||--o{ NOTIFICATIONS : receives
    BUSINESSES ||--o{ NOTIFICATIONS : context
    USERS ||--o{ ACTIVITY_LOGS : performs
    BUSINESSES ||--o{ ACTIVITY_LOGS : scopes
    SUBSCRIPTION_PLANS ||--o{ BUSINESS_SUBSCRIPTIONS : offered
    BUSINESSES ||--|| BUSINESS_SUBSCRIPTIONS : subscribes
    BUSINESS_SUBSCRIPTIONS ||--o{ SUBSCRIPTION_EVENTS : timeline
    BUSINESSES ||--o{ SUBSCRIPTION_EVENTS : owns
    BUSINESSES ||--o{ SUBSCRIPTION_USAGE_COUNTERS : meters
```

## Penjelasan relasi inti

- `users` adalah akun global.
- `customer_profiles` menyimpan data konsumen yang terhubung ke akun.
- `businesses` adalah tenant.
- `business_categories` mengelompokkan tenant dan dikelola super admin.
- `business_users` menentukan akses owner/manager/staff per tenant.
- `business_invitations` menyimpan undangan staff dengan token hash sekali pakai dan masa berlaku 7 hari.
- `memberships` menghubungkan **akun global (`users`)** dengan usaha; satu customer hanya satu membership per usaha. Detail profil konsumen tetap di `customer_profiles` (one-to-one dengan `users`).
- `loyalty_programs` dan `loyalty_stamp_rules` menentukan aturan stamp tiap usaha.
- `loyalty_program_versions` menyimpan snapshot JSON immutable program + aturan; transaksi menyalin snapshot ini agar perubahan konfigurasi tidak mengubah perhitungan lampau.
- `loyalty_wallets` memisahkan saldo berdasarkan membership, program, dan cycle.
- `stamp_ledgers` adalah catatan mutasi yang menjadi sumber audit.
- `transactions` adalah sumber earn stamp.
- `transaction_items` menyimpan baris item; total dihitung server-side.
- `stamp_lot_consumptions` menautkan lot earn dengan ledger yang mengonsumsinya, sehingga expiry dan reversal dapat dihitung per lot.
- `idempotency_keys` mendeduplikasi create/complete/void/refund/adjustment per usaha dan scope.
- `loyalty_rewards` adalah katalog hadiah.
- `reward_redemptions` dan `redemption_tokens` mengelola penukaran staff/QR; `reward_redemptions` juga tertaut ke `loyalty_wallets` (yang dipotong) dan `stamp_ledgers` via `redemption_id` untuk reversal.
- `notifications` diterima oleh `users` (penerima) dan dapat membawa konteks `businesses` (nullable) bila berasal dari usaha tertentu.
- `subscription_plans` adalah katalog paket SaaS dengan harga, interval, kuota, dan daftar fitur.
- `business_subscriptions` menghubungkan satu usaha dengan satu paket aktif beserta status, periode, masa tenggang, dan referensi billing opsional.
- `subscription_events` menyimpan timeline append-only perubahan status/paket langganan.
- `subscription_usage_counters` menyimpan pemakaian volume transaksi per periode; metrik staff/member/program dihitung langsung dari tabel sumber.
- `platform_heartbeats` bukan relasi domain tenant; dipakai halaman operasional untuk memantau scheduler dan queue worker.
