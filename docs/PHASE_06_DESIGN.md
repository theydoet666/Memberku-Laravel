# Desain Phase 06 — Transactions & Stamp Engine

Status: disetujui 14 Desember 2026.

Phase ini menghubungkan konfigurasi loyalitas Phase 05 dengan transaksi nyata. Semua perhitungan
stamp tetap server-side. Reward/redemption tetap menjadi scope Phase 07.

## 1. Batas phase

Sudah termasuk:
- Transaksi manual staff untuk membership pada tenant aktif.
- Item transaksi untuk aturan `item_based`.
- Status `draft`, `completed`, `voided`, `refunded`, `partially_refunded`.
- Nomor transaksi unik per usaha.
- Idempotency untuk create/complete/void/refund/adjustment.
- Wallet per membership + program + cycle.
- Ledger append-only: `earn`, `redeem`, `expire`, `adjustment`, `reversal`, `reset`.
- Earn server-side, expiry per lot, void/refund reversal.
- Riwayat transaksi dan stamp untuk staff dan customer.
- Command expiry dan reconciliation wallet-ledger.

Belum termasuk:
- Reward, redemption, QR redemption, dan pemotongan stamp karena reward (Phase 07).
- Notifikasi dan laporan (Phase 08/09).
- Pembayaran/pajak pihak ketiga; nominal transaksi diinput staff.

## 2. Skema data

### 2.1 `transactions` (baru)
- `id`, `business_id`, `membership_id`
- `transaction_number` varchar 64; unique `(business_id, transaction_number)`
- `idempotency_key` varchar 100 nullable; unique `(business_id, idempotency_key)`
- `subtotal`, `discount_amount`, `tax_amount`, `total_amount` decimal(14,2)
- `refunded_amount` decimal(14,2) default 0
- `currency` char(3) default IDR
- `status` enum: `draft`, `completed`, `voided`, `refunded`, `partially_refunded`
- `occurred_at`, `completed_at` nullable timestamp
- `recorded_by` → `users.id`
- `rule_snapshot` JSON nullable
- `reversed_stamps` integer default 0
- `notes` text nullable
- timestamps
- Index `(business_id, occurred_at)`, `(business_id, membership_id, occurred_at)`

`rule_snapshot` menyimpan daftar program yang dipakai:
```json
{
  "programs": [
    {
      "program_id": 10,
      "version": 3,
      "program": { "...": "..." },
      "rules": [ { "...": "..." } ],
      "evaluation": { "stamps": 2, "breakdown": [ "..." ] }
    }
  ]
}
```

### 2.2 `transaction_items` (baru)
- `id`, `business_id`, `transaction_id`
- `item_code` varchar 80 nullable
- `item_name` varchar 180
- `item_type` enum: `product`, `service`, `other`
- `quantity` decimal(12,3) default 1
- `unit_price` decimal(14,2) default 0
- `line_total` decimal(14,2) default 0
- `metadata` JSON nullable
- timestamps
- Index `(business_id, transaction_id)`

`line_total` dihitung server-side dari `quantity × unit_price`; nilai dari client tidak dipercaya.

### 2.3 `loyalty_wallets` (baru)
- `id`, `business_id`, `membership_id`, `loyalty_program_id`
- `cycle_number` unsigned int default 1
- `balance_stamps` bigint default 0
- `lifetime_earned` unsigned bigint default 0
- `lifetime_redeemed` unsigned bigint default 0
- `status` enum: `active`, `closed`
- timestamps
- unique `(business_id, membership_id, loyalty_program_id, cycle_number)`
- Index `(business_id, membership_id)`
- `CHECK (balance_stamps >= 0)`

Wallet dibuat lazily saat earn pertama atau adjustment. Cycle baru hanya dibuat oleh reset Phase 07.

### 2.4 `stamp_ledgers` (baru)
- `id`, `business_id`, `loyalty_wallet_id`, `membership_id`, `loyalty_program_id`
- `transaction_id` nullable
- `entry_type` enum: `earn`, `redeem`, `expire`, `adjustment`, `reversal`, `reset`
- `stamps_delta` bigint (signed)
- `balance_after` bigint nullable
- `source_type` varchar 64 nullable, `source_id` bigint nullable
- `idempotency_key` varchar 100 nullable; unique `(business_id, idempotency_key)`
- `rule_snapshot` JSON nullable
- `reason` varchar 500 nullable
- `expires_at` timestamp nullable (khusus earn)
- `actor_user_id` nullable
- `posted_at` timestamp
- `created_at` saja (immutable, tanpa `updated_at`)
- Index `(business_id, loyalty_wallet_id, posted_at)`,
  `(business_id, membership_id, posted_at)`,
  `(business_id, expires_at, entry_type)`

Model `StampLedger` menolak `update` dan `delete` lewat event model.

### 2.5 `stamp_lot_consumptions` (baru)
- `id`, `business_id`, `loyalty_wallet_id`
- `earn_ledger_id` → `stamp_ledgers.id`
- `consumption_ledger_id` → `stamp_ledgers.id`
- `consumed_stamps` unsigned bigint
- `consumed_at` timestamp
- timestamps
- Index `(earn_ledger_id)`, `(consumption_ledger_id)`

Sisa lot = `earn.stamps_delta − SUM(consumed_stamps)`. Konsumsi memakai urutan FIFO berdasarkan
`earn.posted_at`, lalu `earn.id`.

### 2.6 `idempotency_keys` (baru)
- `id`, `business_id`, `user_id` nullable
- `scope` varchar 80 (`transaction.create`, `transaction.complete`, `transaction.void`,
  `transaction.refund`, `stamp.adjust`)
- `idempotency_key` varchar 100
- `request_hash` char(64)
- `resource_type` varchar 80 nullable, `resource_id` bigint nullable
- `response_code` smallint nullable, `response_body` JSON nullable
- `expires_at` nullable, `created_at`
- unique `(business_id, scope, idempotency_key)`

Key yang sama dengan hash payload sama mengembalikan resource yang sama. Key sama dengan payload
berbeda ditolak.

### 2.7 `businesses.transaction_number_sequence`
- unsigned bigint default 0.
- Di-increment dengan `lockForUpdate()` pada baris business.
- Nomor: `TRX-{sequence padded 6}`, unik per usaha.

## 3. Enum dan status

### `TransactionStatus`
| Status | Arti | Memberi stamp |
|---|---|---|
| `draft` | Belum selesai | Tidak |
| `completed` | Selesai | Ya, sekali |
| `voided` | Dibatalkan penuh | Tidak; stamp dibalik |
| `refunded` | Refund penuh | Tidak; stamp dibalik |
| `partially_refunded` | Refund sebagian | Sebagian stamp dibalik |

Transisi:
```text
draft     → completed
completed → voided, refunded, partially_refunded
partially_refunded → partially_refunded, refunded
voided    → terminal
refunded  → terminal
```

### `LedgerEntryType`
`earn`, `redeem`, `expire`, `adjustment`, `reversal`, `reset`.

## 4. Service dan alur

### `TransactionService`
- `createDraft(Business, Membership, array $data, User $actor, string $key): Transaction`
  - Authorize `transaction.create`.
  - Membership harus milik business dan berstatus aktif.
  - Hitung subtotal/total dari item, bukan dari client.
  - Simpan transaksi + item, status `draft`, nomor via counter.
  - Idempotent berdasarkan scope `transaction.create`.
- `updateDraft(Business, Transaction, array $data, User $actor): Transaction`
  - Hanya `draft`; item diganti; tidak memberi stamp.
- `complete(Business, Transaction, User $actor, string $key): Transaction`
  - Lock transaksi, lalu lock semua program aktif yang relevan secara terurut `id`.
  - Jika sudah `completed`, kembalikan transaksi (idempotent).
  - Evaluasi setiap program dengan `StampRuleEvaluator`.
  - Buat/ambil wallet cycle aktif, posting `earn` untuk program yang menghasilkan stamp > 0.
  - Simpan `rule_snapshot`, `completed_at`, status `completed`.
  - Idempotent berdasarkan scope `transaction.complete`.
- `void(Business, Transaction, User $actor, string $reason, string $key): Transaction`
  - Authorize `transaction.void`.
  - Hanya transaksi `completed`/`partially_refunded`.
  - Reversal seluruh stamp yang masih tersisa.
- `refund(Business, Transaction, User $actor, string $amount, string $reason, string $key): Transaction`
  - Authorize `transaction.void`.
  - `amount > 0`, total refund kumulatif ≤ `total_amount`.
  - Target reversal kumulatif = `floor(earned_stamps × refunded_amount / total_amount)`.
  - Delta reversal = target − `reversed_stamps`.
  - Status `refunded` bila kumulatif mencapai total, selain itu `partially_refunded`.
- `adjustStamps(Business, Membership, LoyaltyProgram, int $delta, string $reason, User $actor, string $key): StampLedger`
  - Authorize `loyalty.manage`; alasan wajib.
  - Lock wallet, tolak saldo negatif.
  - Posting ledger `adjustment` dengan snapshot program.

### `StampWalletService`
- `walletFor(Business, Membership, LoyaltyProgram, int $cycle = 1): LoyaltyWallet` — firstOrCreate
  di dalam transaksi + lock.
- `post(LoyaltyWallet, LedgerEntryType, int $delta, array $context): StampLedger`
  - Lock wallet; hitung `balance_after`; tolak negatif; update saldo dan lifetime.
  - Wajib `idempotency_key` untuk operasi yang dapat di-retry.
- `consumeLots(LoyaltyWallet, int $stamps, StampLedger $consumption, ?Carbon $asOf): int`
  - FIFO lot yang belum kedaluwarsa; membuat `stamp_lot_consumptions`.
  - Mengembalikan jumlah yang berhasil dikonsumsi.
- `availableLots(LoyaltyWallet, ?Carbon $asOf): Collection`.

### `StampExpiryService`
- `expireDue(): int` — untuk setiap earn ledger dengan `expires_at <= now()` dan sisa > 0:
  - Lock wallet + ledger.
  - Posting satu ledger `expire` per earn lot dengan delta negatif sebesar sisa.
  - Catat konsumsi lot.
  - Idempotency key `expire:{earn_ledger_id}`; run kedua tidak membuat ledger baru.

### `WalletReconciliationService`
- `inspect(): array` — bandingkan `balance_stamps` dengan `SUM(stamps_delta)` per wallet.
- `fix(): int` — set saldo ke hasil ledger dan audit; tidak membuat ledger baru.

## 5. Multi-program

Setiap program aktif yang periodenya mencakup `occurred_at` dievaluasi independen. Masing-masing
punya wallet dan ledger sendiri. Urutan evaluasi: `priority`, lalu `id`. Aturan konflik Phase 05
tetap berlaku pada saat aktivasi.

Alasan: wallet dan cycle sudah per program; menggabungkan stamp lintas program akan membuat
kepemilikan saldo ambigu. Program yang tidak menghasilkan stamp tidak membuat wallet/ledger.

## 6. Snapshot dan konsistensi

- Saat complete, program di-lock sehingga perubahan konfigurasi tidak dapat terjadi di tengah
  perhitungan.
- Snapshot diambil dari `loyalty_program_versions` sesuai `current_version`, lalu evaluasi memakai
  rule pada versi tersebut.
- `transactions.rule_snapshot` menyimpan seluruh program + evaluasi.
- Setiap `earn` ledger menyimpan snapshot program yang relevan.
- `balance_stamps` selalu di-update dalam transaksi database yang sama dengan ledger.
- `CHECK balance_stamps >= 0` mencegah saldo negatif di level database.

## 7. Reversal dan exception

- Void/refund tidak menghapus ledger. Ledger `reversal` bernilai negatif ditambahkan.
- Reversal hanya membalik stamp yang masih tersisa pada lot transaksi tersebut.
- Jika lot sudah dikonsumsi oleh `redeem` atau `adjustment`, reversal ditolak dengan
  `ReversalRequiresReviewException` yang menyebut jumlah stamp bermasalah. Transaksi tidak berubah
  dan audit `transaction.reversal_blocked` dicatat.
- Jika kekurangan disebabkan `expire`, reversal tetap boleh; stamp yang sudah kedaluwarsa tidak
  dihidupkan kembali.
- Partial refund memakai perhitungan proporsional kumulatif dan `reversed_stamps`.

## 8. Route, permission, dan UI

### Route staff
| Route | Permission |
|---|---|
| `GET /app/{business}/transactions` | `transaction.view` |
| `GET /app/{business}/transactions/create` | `transaction.create` |
| `GET /app/{business}/transactions/{transaction}` | `transaction.view`; aksi tulis sesuai izin |
| `POST`/Livewire complete/void/refund | `transaction.create` / `transaction.void` |

### Route customer
| Route | Akses |
|---|---|
| `GET /my/memberships/{membership}/history` | Pemilik membership |

### UI
- `transactions.index`: daftar transaksi, filter status/tanggal, pencarian nomor/member.
- `transactions.create`: pilih member, item dinamis, diskon/pajak, simpan draft atau langsung
  complete. Stamp tidak ditampilkan sebagai input.
- `transactions.show`: detail item, total, status, snapshot stamp, aksi complete/void/refund.
- `membership.show`: saldo stamp per program, histori ledger, form adjustment.
- `membership.history`: riwayat transaksi + ledger untuk customer.
- Dashboard: ringkasan saldo stamp dan transaksi terakhir.
- Sidebar: menu “Transaksi” untuk `transaction.view`.

### Audit
- `transaction.created`, `transaction.updated`, `transaction.completed`,
  `transaction.voided`, `transaction.refunded`, `transaction.reversal_blocked`
- `loyalty.stamps_adjusted`, `loyalty.stamps_expired`, `loyalty.wallet_reconciled`

## 9. Command

```powershell
php artisan memberku:expire-stamps
php artisan memberku:reconcile-loyalty-wallets          # laporan
php artisan memberku:reconcile-loyalty-wallets --fix    # perbaiki saldo
```

Expiry dijadwalkan harian setelah expiry membership. Reconciliation tidak berjalan otomatis.

## 10. Test

Service/unit:
- earn `per_transaction`, `amount_threshold`, `item_based`;
- transaksi draft tidak memberi stamp;
- double complete tidak double earn;
- complete bersamaan tetap satu earn (row lock + idempotency);
- void/refund penuh dan partial reversal;
- reversal ditolak bila stamp sudah dipakai;
- expiry per lot idempotent;
- saldo tidak negatif;
- ledger immutable;
- adjustment dengan alasan;
- reconciliation mendeteksi dan memperbaiki selisih;
- isolasi tenant.

HTTP:
- staff create/complete/void;
- staff tidak boleh void;
- customer hanya melihat riwayat miliknya;
- transaksi tenant lain → 404;
- validasi form dan item.

## 11. Dokumentasi

- `docs/TRANSACTIONS.md` — alur, status, wallet/ledger, expiry, reversal, adjustment, command.
- Update `docs/DATABASE.md`, `docs/ERD.md`, `docs/ROLE_PERMISSION_MATRIX.md`,
  `docs/TECHNICAL_DECISIONS.md`, `README.md`, `docs/PHASE_CHECKLIST.md`.
