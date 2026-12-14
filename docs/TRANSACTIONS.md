# Transaksi & Stamp Engine — MEMBERKU

Dokumen ini menjelaskan implementasi Phase 06. Semua perhitungan stamp dilakukan di server.
Client tidak pernah mengirim jumlah stamp final.

## 1. Batas phase

Sudah tersedia:

- Transaksi manual staff: draf, selesai, void, refund penuh/sebagian.
- Item transaksi untuk aturan `item_based`.
- Nomor transaksi unik per usaha: `TRX-000001`.
- Idempotency untuk create/complete/void/refund/adjustment.
- Wallet per membership + program + cycle.
- Ledger append-only: `earn`, `redeem`, `expire`, `adjustment`, `reversal`, `reset`.
- Earn server-side, expiry per earn lot, reversal void/refund.
- Riwayat transaksi dan stamp untuk staff dan customer.
- Command expiry dan reconciliation wallet-ledger.

Belum termasuk: reward, redemption, QR redemption, laporan, dan notifikasi (Phase 07+).

## 2. Status transaksi

| Status | Arti | Memberi stamp |
|---|---|---|
| `draft` | Belum selesai | Tidak |
| `completed` | Selesai | Ya, sekali |
| `voided` | Dibatalkan penuh | Tidak; stamp dibalik |
| `refunded` | Refund penuh | Tidak; stamp dibalik |
| `partially_refunded` | Refund sebagian | Sebagian stamp dibalik |

Transisi:

```text
draft              → completed
completed          → voided | refunded | partially_refunded
partially_refunded → partially_refunded | refunded
voided             → terminal
refunded           → terminal
```

Hanya transaksi `completed` yang menghasilkan stamp. Draf tidak pernah membuat wallet/ledger.

## 3. Alur pembuatan transaksi

1. Staff membuka `Transaksi → Transaksi baru`.
2. Pilih member aktif, isi item, diskon, pajak, dan waktu transaksi.
3. `line_total` dihitung server-side dari `quantity × unit_price`; total dihitung ulang.
4. Simpan draf atau simpan & selesaikan.
5. Saat selesai, service mengunci transaksi dan semua program aktif, mengevaluasi aturan,
   lalu memposting ledger `earn` per program yang menghasilkan stamp > 0.
6. Snapshot program + hasil evaluasi disimpan di `transactions.rule_snapshot` dan pada
   masing-masing ledger `earn`.

Setiap program aktif dievaluasi independen dan memiliki wallet sendiri. Urutan evaluasi mengikuti
`priority` lalu `id`, tetapi saldo tidak digabung antar program.

## 4. Wallet

`loyalty_wallets` unik pada `(business_id, membership_id, loyalty_program_id, cycle_number)`.

- Wallet dibuat lazily saat earn pertama atau adjustment.
- `balance_stamps` adalah ringkasan; sumber kebenaran tetap `stamp_ledgers`.
- `CHECK (balance_stamps >= 0)` mencegah saldo negatif di level database.
- `lifetime_earned` bertambah saat earn dan berkurang saat reversal.
- `lifetime_redeemed` bertambah saat redeem (Phase 07).

## 5. Ledger append-only

Setiap mutasi stamp adalah baris baru di `stamp_ledgers`:

| Entry | Arti |
|---|---|
| `earn` | Stamp dari transaksi; menyimpan `expires_at` |
| `redeem` | Pemakaian stamp untuk reward (Phase 07) |
| `expire` | Stamp kedaluwarsa per lot |
| `adjustment` | Penyesuaian manual staff dengan alasan wajib |
| `reversal` | Pembalikan void/refund |
| `reset` | Reset siklus (Phase 07) |

Model `StampLedger` menolak `update` dan `delete`. Koreksi dilakukan dengan entri baru.

## 6. Lot dan expiry

`stamp_lot_consumptions` menghubungkan ledger `earn` dengan ledger yang memakainya
(`redeem`, `adjustment` negatif, `reversal`, `expire`).

- Sisa lot = `earn.stamps_delta − SUM(consumed_stamps)`.
- Konsumsi memakai FIFO berdasarkan `posted_at`, lalu `id`.
- Stamp positif dari adjustment juga dapat dikonsumsi sebagai lot tanpa masa kedaluwarsa.
- `memberku:expire-stamps` membuat satu ledger `expire` per earn lot yang lewat `expires_at`.
- Idempotency key expiry: `expire:{earn_ledger_id}`. Menjalankan command dua kali tidak
  membuat ledger ganda.
- Expiry dijadwalkan harian pukul 00:15 setelah expiry membership.

## 7. Void dan refund

### Void

- Hanya untuk transaksi `completed` atau `partially_refunded`.
- Membalik seluruh stamp yang masih tersisa pada lot transaksi.
- Ledger `reversal` bernilai negatif; ledger lama tidak dihapus.
- Jika sebagian stamp sudah dipakai `redeem`/`adjustment`, reversal ditolak dengan
  `ReversalRequiresReviewException`, transaksi tidak berubah, dan audit
  `transaction.reversal_blocked` dicatat.
- Jika kekurangan hanya karena `expire`, reversal tetap boleh; stamp kedaluwarsa tidak dihidupkan.

### Refund

- Nominal refund harus > 0 dan total kumulatif tidak melebihi `total_amount`.
- Target reversal kumulatif = `floor(earned_stamps × refunded_amount / total_amount)`.
- Delta reversal = target − `reversed_stamps`.
- Status menjadi `partially_refunded` sampai kumulatif mencapai total, lalu `refunded`.
- Partial refund berulang memakai perhitungan kumulatif sehingga tidak membalik stamp dua kali.

## 8. Penyesuaian manual

- Izin `loyalty.manage`; alasan wajib.
- Delta tidak boleh nol dan dibatasi agar tidak ekstrem.
- Saldo tidak boleh negatif.
- Adjustment negatif mengonsumsi lot FIFO sehingga reversal transaksi dapat mendeteksi
  stamp yang sudah dipakai.
- Audit: `loyalty.stamps_adjusted`.

## 9. Idempotency

Tabel `idempotency_keys` unik pada `(business_id, scope, idempotency_key)`.

Scope yang dipakai:

- `transaction.create`
- `transaction.complete`
- `transaction.void`
- `transaction.refund`
- `stamp.adjust`

Key yang sama dengan payload sama mengembalikan resource yang sama. Key yang sama dengan payload
berbeda ditolak. Ledger juga menyimpan `idempotency_key` unik per usaha sebagai lapisan kedua.

## 10. Nomor transaksi

- Counter `businesses.transaction_number_sequence`.
- Di-increment dengan `lockForUpdate()` pada baris business.
- Format `TRX-{sequence padded 6}`.
- Unique `(business_id, transaction_number)`.

## 11. Command

```powershell
php artisan memberku:expire-stamps
php artisan memberku:reconcile-loyalty-wallets          # laporan, exit code gagal bila ada selisih
php artisan memberku:reconcile-loyalty-wallets --fix    # perbaiki saldo dari ledger
```

Reconciliation tidak membuat ledger baru; ia hanya menyelaraskan `balance_stamps` dengan
`SUM(stamps_delta)` dan mencatat audit `loyalty.wallet_reconciled`.

## 12. Route dan UI

| Route | Akses |
|---|---|
| `GET /app/{business}/transactions` | `transaction.view` |
| `GET /app/{business}/transactions/create` | `transaction.create` |
| `GET /app/{business}/transactions/{transaction}` | `transaction.view`; aksi tulis sesuai izin |
| `GET /my/memberships/{membership}/history` | Pemilik membership |

- `transactions.index`: filter status, pencarian nomor/member/nama.
- `transactions.create`: item dinamis, diskon/pajak, simpan draf atau langsung selesai.
- `transactions.show`: detail, snapshot stamp, ledger terkait, complete/void/refund.
- `membership.show`: saldo per program, histori stamp, form adjustment.
- `membership.history`: riwayat transaksi + stamp untuk customer.
- Dashboard customer menampilkan saldo stamp per membership.
- Sidebar staff menampilkan menu Transaksi bila memiliki `transaction.view`.

## 13. Audit event

- `transaction.created`
- `transaction.updated`
- `transaction.completed`
- `transaction.voided`
- `transaction.refunded`
- `transaction.reversal_blocked`
- `loyalty.stamps_adjusted`
- `loyalty.stamps_expired`
- `loyalty.wallet_reconciled`

## 14. Test

- `tests/Feature/Transactions/TransactionServiceTest.php` — earn per tipe aturan, draf, double
  complete, idempotency, void, partial refund, reversal ditolak, adjustment, nomor transaksi,
  isolasi tenant, permission void.
- `tests/Feature/Transactions/StampEngineTest.php` — saldo ledger, immutability, expiry per lot,
  reconciliation, saldo negatif, tenant scoping.
- `tests/Feature/Transactions/TransactionHttpTest.php` — akses staff/customer, create+complete,
  kontrol void tersembunyi untuk staff, riwayat customer, validasi form.
- `tests/Feature/Transactions/LoyaltyCommandTest.php` — command expiry dan reconciliation.

Concurrency: service memakai `lockForUpdate()` dan unique constraint. Test double complete
menjalankan dua permintaan berurutan dengan key berbeda pada transaksi yang sama. Simulasi
paralel penuh memerlukan worker terpisah; environment Windows pengembangan tidak menjalankan
test paralel proses ganda, sehingga jaminan konkurensi diverifikasi lewat row lock + unique
constraint di MySQL.
