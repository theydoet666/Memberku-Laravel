# Phase 07 — Rewards & Redemption (Desain)

Status: disetujui untuk implementasi.
Acuan requirement: `docs/PROMPTS_OPENCODE.md` baris 329–373 dan `docs/ROADMAP.md`.

## 1. Ruang lingkup

Sudah tersedia sejak Phase 06: transaksi, wallet, ledger append-only, earn server-side,
expiry per lot, reversal, adjustment, dan reconciliation.

Phase 07 menambahkan:

1. CRUD reward per program: nama, deskripsi, gambar, biaya stamp, stok, periode,
   limit per member, instruksi, status, dan mode penukaran.
2. Katalog reward customer dengan indikator kelayakan.
3. Penukaran dibantu staff (staff-assisted redemption).
4. QR redemption: request customer, token acak kuat, hash tersimpan, expiry singkat,
   sekali pakai, terikat business/membership/reward/redemption, scan + konfirmasi staff.
5. Lock wallet, stok reward, dan token saat konfirmasi.
6. `deduct_cost` memotong stamp sesuai biaya; `reset_on_reward` mereset saldo siklus.
7. Status redemption: `pending`, `confirmed`, `fulfilled`, `cancelled`, `expired`.
8. Pembatalan, reversal, dan audit.
9. Limit per member serta stok yang aman terhadap konkurensi.

Di luar scope: notifikasi, laporan, PWA, dan UX customer final (Phase 08+).

## 2. Skema data

### `businesses`

- Tambah `redemption_number_sequence` (`unsignedBigInteger`, default 0) untuk nomor
  redemption per usaha.

### `loyalty_rewards`

| Kolom | Tipe | Catatan |
|---|---|---|
| `business_id` | FK businesses | tenant |
| `loyalty_program_id` | FK loyalty_programs | program sumber stamp |
| `name` | varchar(180) | |
| `description` | text nullable | |
| `image_path` | varchar(500) nullable | path storage, bukan URL eksternal |
| `stamp_cost` | unsigned int | > 0 |
| `stock_quantity` | unsigned int nullable | null = tanpa batas |
| `redeemed_quantity` | unsigned int default 0 | naik saat confirm, turun saat cancel |
| `max_per_member` | unsigned int nullable | null = tanpa batas |
| `active_from` | timestamp nullable | |
| `active_until` | timestamp nullable | |
| `redemption_mode` | enum nullable | override mode program |
| `status` | enum `draft/active/inactive/ended` | default draft |
| `terms` | text nullable | instruksi penukaran |
| `sort_order` | unsigned int default 0 | urutan katalog |
| timestamps | | |

Constraint:

- `CHECK (stock_quantity IS NULL OR redeemed_quantity <= stock_quantity)`.
- Index `(business_id, status, loyalty_program_id)` dan `(business_id, status, sort_order)`.

### `reward_redemptions`

| Kolom | Tipe | Catatan |
|---|---|---|
| `business_id` | FK | |
| `membership_id` | FK | |
| `loyalty_program_id` | FK | snapshot program saat request |
| `loyalty_reward_id` | FK | |
| `loyalty_wallet_id` | FK | wallet yang dipakai |
| `redemption_number` | varchar(64) | `RDM-000001` per usaha |
| `stamps_charged` | unsigned int default 0 | 0 selama pending |
| `stamps_restored` | unsigned int default 0 | idempotensi cancel |
| `mode_applied` | enum `reset_on_reward/deduct_cost` | mode final |
| `status` | enum `pending/confirmed/fulfilled/cancelled/expired` | |
| `requested_at` | timestamp | |
| `confirmed_at` | timestamp nullable | |
| `fulfilled_at` | timestamp nullable | |
| `cancelled_at` | timestamp nullable | |
| `requested_by_user_id` | FK users nullable | customer atau staff |
| `confirmed_by_user_id` | FK users nullable | staff |
| `fulfilled_by_user_id` | FK users nullable | staff |
| `idempotency_key` | varchar(100) nullable | unik per usaha |
| `cancel_reason` | varchar(500) nullable | |
| `notes` | text nullable | |
| timestamps | | |

Unique `(business_id, redemption_number)` dan `(business_id, idempotency_key)`.
Index `(business_id, status, requested_at)`, `(business_id, membership_id, status)`,
`(business_id, loyalty_reward_id, status)`.

### `redemption_tokens`

| Kolom | Tipe | Catatan |
|---|---|---|
| `business_id` | FK | |
| `reward_redemption_id` | FK unique | satu token aktif per redemption |
| `token_hash` | char(64) unique | SHA-256, token mentah tidak disimpan |
| `expires_at` | timestamp | default +2 menit |
| `consumed_at` | timestamp nullable | |
| `created_at` | timestamp | |

### `stamp_ledgers`

- Tambah `redemption_id` (FK `reward_redemptions`, nullable, `restrictOnDelete`) agar
  ledger `redeem`, `reset`, dan reversal pembatalan dapat ditelusuri.

## 3. Enum dan status

### `RewardStatus`

```text
draft → active
active → inactive | ended
inactive → active | ended
ended → terminal
```

Hanya reward `active` yang dapat ditukar. Reward `ended` tidak dapat diubah.

### `RedemptionStatus`

| Status | Stok | Stamp | Kuota member | Terminal |
|---|---|---|---|---|
| `pending` | belum dipotong | belum dipotong | dihitung | tidak |
| `confirmed` | dipotong | dipotong | dihitung | tidak |
| `fulfilled` | dipotong | dipotong | dihitung | ya |
| `cancelled` | dikembalikan jika confirmed | dikembalikan jika confirmed | dilepas | ya |
| `expired` | belum dipotong | belum dipotong | dilepas | ya |

Transisi:

```text
pending   → confirmed | cancelled | expired
confirmed → fulfilled | cancelled
fulfilled → terminal
cancelled → terminal
expired   → terminal
```

## 4. Mode penukaran

Mode final = `reward.redemption_mode ?? program.accumulation_mode`.

- `deduct_cost`: saldo harus ≥ `stamp_cost`; ledger `redeem` −`stamp_cost`;
  lot dikonsumsi FIFO. Sisa stamp tetap.
- `reset_on_reward`: saldo harus ≥ `stamp_cost`; ledger `reset` sebesar −seluruh saldo
  siklus; lot dikonsumsi FIFO; saldo menjadi 0. `stamps_charged` mencatat seluruh saldo
  yang direset. Cycle number belum bertambah pada Phase 07 karena program belum memiliki
  konfigurasi panjang siklus; reset tercatat sebagai entri ledger.

`mode_applied` disimpan agar histori tidak berubah bila konfigurasi reward diubah.

## 5. Alur penukaran

### 5.1 Staff-assisted

1. Staff membuka reward atau halaman penukaran, memilih member.
2. Server menampilkan kelayakan (saldo, stok, limit, periode).
3. Staff menekan “Tukar sekarang”.
4. Service mengunci wallet + reward, memeriksa ulang, memotong stamp, menambah stok
   terpakai, lalu membuat redemption `confirmed`.
5. Staff dapat menandai `fulfilled` setelah reward diserahkan.
6. Idempotency key mencegah double charge.

### 5.2 QR redemption

1. Customer membuka katalog reward miliknya dan memilih reward.
2. Server membuat redemption `pending` + token acak 32 byte (URL-safe base64).
3. Token mentah dikembalikan sekali ke customer; yang disimpan hanya SHA-256.
4. Masa berlaku token 2 menit; customer dapat menerbitkan ulang token (token lama gugur).
5. Staff pada tenant yang sama memindai/menempel token lalu mengonfirmasi.
6. Konfirmasi mengunci token, reward, dan wallet; memeriksa ulang kelayakan; memotong
   stamp + stok; menandai token `consumed_at` dan redemption `confirmed`.
7. Redemption `pending` yang tokennya kedaluwarsa ditandai `expired` oleh command.

Aturan wajib:

- Satu token hanya dapat dikonfirmasi sekali (row lock + `consumed_at` + unique hash).
- Token tenant lain ditolak tanpa membocorkan data.
- Token mentah tidak pernah masuk log/audit/metadata; hanya hash dan ID redemption.
- Stok, saldo wallet, dan kuota member tidak boleh negatif/terlampaui.

## 6. Limit, stok, dan konkurensi

- Kuota member dihitung dari redemption berstatus `pending`, `confirmed`, `fulfilled`.
  `cancelled` dan `expired` melepas kuota.
- Stok dipotong saat konfirmasi, bukan saat request. Dua request terakhir untuk stok
  tersisa satu dapat hidup bersamaan; konfirmasi kedua gagal “stok habis”.
- Semua pemeriksaan ulang dilakukan di dalam `DB::transaction` dengan `lockForUpdate()`
  pada reward, wallet, token, dan baris redemption.
- `LoyaltyWallet::post()` tetap menjadi satu-satunya jalur mutasi saldo, sehingga saldo
  tidak pernah negatif.

## 7. Pembatalan dan reversal

- `pending → cancelled`: tanpa perubahan stamp/stok; token dianggap gugur.
- `confirmed → cancelled` (kedua mode):
  - membuat ledger `reversal` +`stamps_charged` dengan `redemption_id`;
  - menghapus tautan `stamp_lot_consumptions` milik ledger `redeem`/`reset` redemption
    tersebut agar lot asal kembali tersedia (ledger tetap immutable);
  - mengurangi `redeemed_quantity` reward;
  - menaikkan `stamps_restored`; idempotent via `redeem-cancel:{redemption_id}`.
- `fulfilled` tidak dapat dibatalkan; koreksi dilakukan lewat adjustment manual.
- Alasan pembatalan wajib.
- Void/refund transaksi yang stamp-nya sudah dipakai redemption tetap ditolak
  `ReversalRequiresReviewException` (perilaku Phase 06 dipertahankan).

## 8. Idempotency

Scope pada `idempotency_keys`:

- `redemption.request`
- `redemption.staff_redeem`
- `redemption.confirm`
- `redemption.fulfill`
- `redemption.cancel`

Redemption juga menyimpan `idempotency_key` unik per usaha. Ledger memakai key:

- `redeem:{redemption_id}` atau `reset:{redemption_id}`
- `redeem-cancel:{redemption_id}`

## 9. Nomor redemption

- Counter `businesses.redemption_number_sequence` + `lockForUpdate()`.
- Format `RDM-{6 digit}`.
- Unique `(business_id, redemption_number)`.

## 10. Service dan command

- `RewardService`: create, update, changeStatus, delete (draft tanpa redemption).
- `RedemptionService`: staffRedeem, request, confirmByToken, fulfill, cancel,
  expirePending, eligibility, reissueToken.
- `RedemptionTokenService` (atau bagian dari `RedemptionService`): issue/hash/validate.
- `memberku:expire-redemptions`: menandai `pending` yang tokennya kedaluwarsa sebagai
  `expired`; idempotent; dijadwalkan setiap menit.

## 11. Route dan UI

### Staff

| Route | Akses |
|---|---|
| `GET /app/{business}/rewards` | `reward.view` |
| `GET /app/{business}/rewards/{reward}` | `reward.view`; tulis butuh `reward.manage` |
| `GET /app/{business}/redemptions` | `reward.redeem` |
| `GET /app/{business}/redemptions/{redemption}` | `reward.redeem` atau `reward.manage` |

- `rewards.index`: daftar + form create (manage).
- `rewards.show`: edit, status, panel tukar untuk member, riwayat redemption reward.
- `redemptions.index`: filter status, form scan token, konfirmasi.
- `redemptions.show`: detail, fulfill, cancel.
- Sidebar: menu “Reward” dan “Penukaran”.

### Customer

| Route | Akses |
|---|---|
| `GET /my/memberships/{membership}/rewards` | pemilik membership |

- Katalog reward aktif + indikator kelayakan.
- Tombol “Minta penukaran” membuat pending + menampilkan QR/token sekali.
- Daftar redemption milik membership tersebut.
- Kepemilikan diverifikasi di mount; membership lain → 404.

QR dirender sebagai SVG server-side memakai `bacon/bacon-qr-code` (sudah ada di
`composer.json`). Payload QR adalah token mentah; token hanya ditampilkan pada sesi
setelah diterbitkan/diterbitkan ulang.

## 12. Permission dan audit

Permission sudah tersedia pada `BusinessRole`:

- Owner: view/manage/redeem.
- Manager: view/manage/redeem.
- Staff: view/redeem, tanpa manage.

Policy: `LoyaltyRewardPolicy`, `RewardRedemptionPolicy`.

Audit event:

- `reward.created`, `reward.updated`, `reward.status_changed`, `reward.deleted`
- `redemption.requested`, `redemption.token_reissued`, `redemption.confirmed`,
  `redemption.fulfilled`, `redemption.cancelled`, `redemption.expired`
- `redemption.rejected` untuk percobaan konfirmasi yang gagal (tanpa token mentah)

## 13. Test wajib

- Staff redemption (deduct dan reset).
- QR create/scan/confirm.
- Token kedaluwarsa, sudah dipakai, dan milik tenant lain ditolak.
- Duplicate confirm idempotent dan hanya memotong sekali.
- Konkurensi/dua konfirmasi berurutan pada redemption sama.
- Stok habis dan limit member.
- Cancel/reversal mengembalikan stamp, stok, dan lot.
- Fulfill dan larangan cancel setelah fulfilled.
- Perbandingan reset vs deduct.
- Cross-tenant QR/reward/redemption → 404/ditolak.
- Command expiry idempotent.
- Token mentah tidak muncul di audit log.

## 14. Dokumentasi

- Baru: `docs/REWARDS.md` (panduan operasional + alur QR).
- Diperbarui: `README.md`, `docs/DATABASE.md`, `docs/ERD.md`,
  `docs/ROLE_PERMISSION_MATRIX.md`, `docs/TECHNICAL_DECISIONS.md`,
  `docs/PHASE_CHECKLIST.md`.
