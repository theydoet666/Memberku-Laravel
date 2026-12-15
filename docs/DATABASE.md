# Database Design — MEMBERKU (MySQL 8)

## 1. Konvensi

- Engine: InnoDB.
- Charset: utf8mb4 / collation `utf8mb4_0900_ai_ci` (sesuaikan bila server tidak mendukung).
- Primary key: BIGINT UNSIGNED auto increment.
- Waktu disimpan UTC (`DATETIME(6)`).
- Nominal menggunakan `DECIMAL(14,2)`.
- ID tenant dicantumkan pada tabel operasional yang perlu isolasi langsung.
- Migration Laravel adalah sumber skema yang dieksekusi; SQL di `database/schema.sql` adalah baseline referensi.
- Data loyalty tidak dihapus fisik.

## 2. Daftar Tabel

### Identity dan tenant
- `users`: identitas login global.
- `customer_profiles`: profil konsumen.
- `businesses`: tenant/usaha, termasuk pengaturan nomor member dan branding.
- `business_categories`: kategori usaha yang dikelola super admin.
- `business_users`: relasi user ke usaha dan role.
- `business_invitations`: undangan staff dengan token hash sekali pakai.
- `business_settings`: pengaturan tenant.

### Membership
- `memberships`: satu baris per customer (`users.id`) per business; nomor member unik per usaha dan format tenant.
- `membership_status_histories`: histori status append-only.
- `membership_cards`: kartu digital dan identitas QR; `public_code` terenkripsi + `public_code_hash` untuk lookup.

### Loyalty
- `loyalty_programs`: program stamp milik usaha, termasuk status, periode, mode akumulasi, masa berlaku stamp, stacking, prioritas, minimum transaksi, cap, dan `current_version`.
- `loyalty_stamp_rules`: aturan earn stamp per program (per transaksi, kelipatan nominal, item).
- `loyalty_program_versions`: snapshot JSON immutable program + aturan untuk versioning.
- `loyalty_wallets`: saldo per membership, program, dan cycle.
- `stamp_ledgers`: append-only ledger.
- `stamp_lot_consumptions`: pemakaian lot earn/adjustment positif untuk expiry dan reversal.
- `loyalty_rewards`: reward katalog.
- `reward_redemptions`: proses penukaran.
- `redemption_tokens`: token QR sekali pakai.

### Transaksi dan operasi
- `transactions`: transaksi usaha.
- `transaction_items`: detail item.
- `notifications`: notifikasi.
- `activity_logs`: audit trail.
- `idempotency_keys`: deduplikasi request kritis.

### SaaS subscription dan platform operations
- `subscription_plans`: katalog paket, harga, kuota, fitur, dan paket default.
- `business_subscriptions`: satu baris status langganan aktif per usaha.
- `subscription_events`: timeline append-only perubahan langganan.
- `subscription_usage_counters`: counter pemakaian periode (volume transaksi).
- `platform_heartbeats`: heartbeat scheduler dan queue worker.

## 3. Aturan penting

1. Unique membership: `(business_id, customer_id)`.
2. Unique member number: `(business_id, member_number)`.
3. Wallet unique: `(business_id, membership_id, loyalty_program_id, cycle_number)`.
4. Ledger harus memiliki delta signed dan source reference.
5. `stamp_ledgers` tidak boleh di-update/delete oleh aplikasi setelah status posted.
6. Semua write stamp/redemption dilakukan dalam DB transaction dengan lock.
7. Program mode: `reset_on_reward` atau `deduct_cost`; dukungan keduanya berarti owner dapat memilih mode yang diinginkan per program/reward.
8. Expiry: wallet/earn lot atau ledger earn menyimpan `expires_at`; job membuat ledger `expire`.
9. Rule calculation dilakukan di backend dan snapshot rule disimpan.
10. Hindari cascade delete untuk histori transaksi, stamp, dan redemption.
11. `businesses.slug` unik global, termasuk terhadap baris yang sudah soft-delete.
12. `business_invitations.token_hash` unik dan hanya menyimpan hash SHA-256; token mentah tidak pernah masuk database.
13. `businesses.business_category_id` memakai `nullOnDelete`; kategori yang masih dipakai tidak boleh dihapus dari aplikasi.
14. Status usaha (`pending`, `active`, `suspended`, `archived`) hanya diubah super admin dan dicatat di `activity_logs`.
15. `memberships.customer_id` merujuk ke `users` (akun global), bukan `customer_profiles`; detail profil tetap di `customer_profiles`.
16. `membership_cards.public_code` disimpan terenkripsi (Laravel `encrypted`), dan `public_code_hash` unik per `business_id` untuk lookup tanpa menyimpan token mentah.
17. `businesses.member_number_sequence` adalah counter atomik yang di-increment di dalam transaksi dengan row lock untuk menjamin nomor member unik per usaha.
18. `loyalty_programs.status` memakai enum `draft`, `active`, `paused`, `ended`; `ended` bersifat terminal dan baris tidak dihapus.
19. `loyalty_programs` menyimpan `priority`, `minimum_transaction_amount`, `max_stamps_per_transaction`, dan `current_version`; hanya program `draft` yang boleh dihapus.
20. `loyalty_stamp_rules.rule_type` memakai enum `per_transaction`, `amount_threshold`, `item_based`; konfigurasi item disimpan di `item_rule_json`.
21. `loyalty_program_versions` unik pada `(loyalty_program_id, version_number)` dan menyimpan snapshot program + rules saat dibuat/diaktifkan/diubah ketika status bukan `draft`.
22. Program aktif yang periodenya tumpang tindih wajib memakai `stacking_mode` yang sama dan `priority` berbeda; stacking `priority` mewajibkan prioritas aturan unik.
23. `transactions` unik pada `(business_id, transaction_number)` dan `(business_id, idempotency_key)`; counter `businesses.transaction_number_sequence` menghasilkan `TRX-{6 digit}` per usaha.
24. `transactions.refunded_amount` menyimpan total refund kumulatif; `reversed_stamps` menyimpan stamp yang sudah dibalik agar partial refund tidak menggandakan reversal.
25. `transactions.rule_snapshot` menyimpan program, versi, rules, dan hasil evaluasi server-side saat transaksi diselesaikan.
26. `transaction_items.line_total` dihitung server-side dari `quantity × unit_price`; nilai dari client tidak dipercaya.
27. `loyalty_wallets` memiliki `CHECK (balance_stamps >= 0)`; saldo selalu di-update dalam transaksi database yang sama dengan ledger.
28. `stamp_ledgers` append-only tanpa `updated_at`; model menolak update/delete. Unique `(business_id, idempotency_key)` menjadi lapisan deduplikasi kedua.
29. `stamp_lot_consumptions` menautkan ledger `earn`/adjustment positif ke ledger konsumsi; sisa lot = delta − total konsumsi, dialokasikan FIFO.
30. `idempotency_keys` unik pada `(business_id, scope, idempotency_key)` dan menyimpan hash payload + referensi resource hasil.
31. `loyalty_rewards.status` memakai enum `draft`, `active`, `inactive`, `ended`; `ended` bersifat terminal dan baris tidak dihapus. Hanya `draft` tanpa riwayat penukaran yang boleh dihapus.
32. `loyalty_rewards.stock_quantity` boleh `NULL` (tanpa batas); `redeemed_quantity` naik saat konfirmasi dan turun saat pembatalan, dijaga oleh `CHECK (stock_quantity IS NULL OR redeemed_quantity <= stock_quantity)`.
33. `loyalty_rewards.redemption_mode` boleh `NULL` yang berarti mengikuti `loyalty_programs.accumulation_mode`; nilai efektif `deduct_cost` atau `reset_on_reward`.
34. `reward_redemptions.status` memakai enum `pending`, `confirmed`, `fulfilled`, `cancelled`, `expired`; stok dan stamp hanya dipotong pada status `confirmed`/`fulfilled`.
35. `reward_redemptions.redemption_number` unik per usaha; counter `businesses.redemption_number_sequence` menghasilkan `RDM-{6 digit}`.
36. `redemption_tokens` hanya menyimpan `token_hash` SHA-256 (bukan token mentah), unik per redemption, TTL singkat (2 menit), dan sekali pakai via `consumed_at`.
37. `stamp_ledgers.redemption_id` menautkan ledger `redeem`/`reset`/`reversal` ke `reward_redemptions`; pembatalan `confirmed` menghapus tautan `stamp_lot_consumptions` dari ledger redeem/reset sebelum menulis `reversal`.
38. `notifications` menyimpan `user_id` (penerima), `business_id` nullable (konteks usaha), `type`, `title`, `body`, `data` (JSON), dan `read_at`; index `(user_id, read_at, created_at)`. `business_id` memakai `nullOnDelete`.
39. `notifications.data` tidak boleh memuat raw token/ID sensitif; hanya referensi opaque (`member_number`, `redemption_number`, `transaction_number`, jumlah stamp). Body menyertakan nama usaha sebagai konteks.
40. `users.notification_preferences` adalah JSON `{ in_app: [kategori...], email: [kategori...] }`; kehadiran kategori berarti aktif, default semua aktif. Preferensi berlaku global per akun.
41. `subscription_plans.code` unik. Hanya satu paket boleh `is_default = true`; paket default wajib `is_active = true` dan tidak dapat dinonaktifkan. `NULL` pada kolom limit berarti tanpa batas.
42. `business_subscriptions.business_id` unik sehingga setiap usaha memiliki tepat satu langganan aktif. Status memakai enum `trial`, `active`, `past_due`, `suspended`, `cancelled`, `expired`.
43. Transisi status langganan divalidasi di service, bukan hanya di UI. `subscription_events` bersifat append-only dan menyimpan `from_status`, `to_status`, `source`, `idempotency_key`, serta metadata.
44. `subscription_events` unik pada `(business_id, idempotency_key)` untuk deduplikasi event eksternal/manual. Kolom `idempotency_key` boleh `NULL` untuk event yang tidak memerlukan deduplikasi.
45. `subscription_usage_counters` unik pada `(business_id, metric, period_start)`; hanya metrik volume transaksi yang memakai counter, sedangkan staff/member/program dihitung live.
46. Konsumsi kuota dilakukan dalam DB transaction dengan `lockForUpdate` pada baris langganan/counter agar batas tidak terlampaui oleh request paralel.
47. `businesses` baru otomatis mendapat langganan trial melalui observer. Tenant lama di-backfill sebagai `active` oleh migration Phase 10.
48. `platform_heartbeats.name` unik (`scheduler`, `queue`) dan menyimpan `last_seen_at` untuk monitoring halaman operasional.

## 4. SQL Baseline

File `database/schema.sql` yang disertakan berisi DDL baseline. Dalam implementasi Laravel, pecah menjadi migration berurutan dan tambahkan seeders untuk role/status/demo data.
