# Rewards & Redemption — MEMBERKU

Dokumen ini menjelaskan operasional reward dan penukaran stamp (Phase 07). Cakupan teknis lengkap ada di
[`PHASE_07_DESIGN.md`](PHASE_07_DESIGN.md) dan keputusan implementasi di [`TECHNICAL_DECISIONS.md`](TECHNICAL_DECISIONS.md).

## 1. Ringkasan

Reward adalah hadiah yang bisa ditukar member dengan stamp. Setiap reward terikat pada satu **program
loyalitas** dan satu **usaha**. Ada dua jalur penukaran:

1. **Penukaran staff** — staff/owner/manager menukarkan reward langsung untuk member di kasir. Stamp dan stok
   langsung dipotong (status `confirmed`).
2. **Penukaran QR** — customer meminta penukaran dari aplikasinya dan mendapat token QR sekali pakai; staff
   memindai/menempel token untuk mengonfirmasi. Stamp dan stok baru dipotong saat konfirmasi.

## 2. Konsep kunci

| Konsep | Penjelasan |
|---|---|
| **Reward** | Katalog hadiah: nama, deskripsi, gambar, biaya stamp, stok, periode aktif, limit per member, instruksi, status, mode penukaran. |
| **Status reward** | `draft` → `active` → `inactive`/`ended`. `ended` terminal. Hanya reward `active` yang bisa ditukar. |
| **Mode penukaran** | `deduct_cost` (potong sebesar biaya) atau `reset_on_reward` (reset seluruh saldo siklus). Bila reward tidak menentukan, mengikuti program. |
| **Redemption** | Satu proses penukaran oleh satu member untuk satu reward. |
| **Status redemption** | `pending` → `confirmed` → `fulfilled`; atau `cancelled`/`expired`. |
| **Token QR** | Token acak 32 byte, berlaku 2 menit, sekali pakai. Database hanya menyimpan hash SHA-256. |

## 3. Siklus hidup reward

```text
draft ──> active ──> inactive ──> active ──> ended (terminal)
             │
             └──> ended (terminal)
```

- Reward dibuat sebagai **draf**; tidak bisa ditukar.
- **Aktivasi** memerlukan program loyalitas berstatus `active`, periode reward belum berakhir, dan stok belum
  habis.
- Reward **`inactive`** tidak tampil di katalog customer dan tidak bisa ditukar.
- Reward **`ended`** terminal: tidak bisa diubah atau diaktifkan kembali, menjaga histori penukaran tetap stabil.
- Hanya reward **draf** yang belum pernah dipakai yang bisa dihapus.

## 4. Kelayakan penukaran

Sebelum menukar, sistem memeriksa (`RedemptionService::eligibility`):

1. Membership dan reward milik usaha yang sama.
2. Membership `active` dan belum kedaluwarsa.
3. Reward `active` dan berada dalam periode aktif.
4. Program loyalitas `active` dan berada dalam periode.
5. Stok masih tersedia.
6. Kuota per member belum tercapai (bila `max_per_member` diisi).
7. Saldo stamp mencukupi biaya reward.

Hasil kelayakan ditampilkan ke staff (di detail reward) dan ke customer (di katalog), lengkap dengan alasannya.

## 5. Alur penukaran staff

1. Buka **Reward** → pilih reward → panel **Tukar untuk member**.
2. Pilih member. Sistem menampilkan kelayakan (saldo, stok, kuota, mode, jumlah yang akan dipotong).
3. Klik **Tukar sekarang**.
4. Sistem membuat redemption `confirmed`, memotong stamp (satu ledger `redeem` atau `reset`), mengurangi stok,
   dan mencatat audit.
5. Saat reward diserahkan, buka detail penukaran → **Tandai sudah diserahkan** (`fulfilled`).

## 6. Alur penukaran QR (customer + staff)

### Customer

1. Buka kartu member → **Tukar stamp** (`/my/memberships/{membership}/rewards`).
2. Pilih reward yang memenuhi syarat → **Minta penukaran**.
3. Token QR muncul **sekali** beserta batas waktunya (2 menit). Tunjukkan ke kasir.
4. Jika token kedaluwarsa sebelum dipindai, klik **Tampilkan QR baru** di daftar penukaran (token lama hangus).

### Staff

1. Buka **Penukaran** (`/app/{business}/redemptions`).
2. Tempel/pindai token dari customer → **Konfirmasi penukaran**.
3. Sistem memotong stamp, mengurangi stok, menandai token terpakai, dan mengubah status ke `confirmed`.
4. Penyerahan reward dilakukan lewat **Tandai sudah diserahkan**.

### Aturan keamanan token

- Token hanya dipakai sekali; token yang sudah dipakai ditolak.
- Token kedaluwarsa (2 menit) ditolak.
- Token dari usaha lain ditolak (cross-tenant).
- Token mentah hanya ditampilkan ke customer dan **tidak pernah** ditulis ke log/audit/database.

## 7. Pembatalan & reversal

| Status saat dibatalkan | Efek |
|---|---|
| `pending` | Tidak ada stamp/stok yang dipotong; hanya melepaskan kuota. |
| `confirmed` | Stamp dikembalikan (ledger `reversal`), stok dikembalikan, tautan konsumsi lot dihapus. |
| `fulfilled` | **Tidak dapat dibatalkan.** |
| `expired` | Tidak dapat dibatalkan (sudah final). |

Pembatalan `confirmed` menjamin: **saldo tidak pernah negatif**, **stok tidak melebihi awal**, dan **satu
penukaran hanya memotong stamp sekali** (ledger reversal berpasangan dengan ledger redeem/reset).

## 8. Limit per member & stok

- `max_per_member` membatasi jumlah penukaran `pending` + `confirmed` + `fulfilled` per member. `NULL` berarti
  tanpa batas.
- `stock_quantity` `NULL` berarti tanpa batas. Bila diisi, `redeemed_quantity` tidak boleh melebihi stok
  (dijaga constraint database).
- Stok berkurang saat **konfirmasi** (staff atau QR), bukan saat permintaan QR.

## 9. Kedaluwarsa otomatis

Penukaran QR `pending` yang tokennya kedaluwarsa otomatis berstatus `expired` oleh perintah berikut (terjadwal
tiap menit):

```powershell
php artisan memberku:expire-redemptions
```

Karena stamp dan stok belum dipotong pada status `pending`, kedaluwarsa hanya melepaskan kuota member.

## 10. Permission

| Aksi | Permission |
|---|---|
| Lihat katalog & detail reward | `reward.view` |
| CRUD reward & ubah status | `reward.manage` |
| Tukar (staff) & konfirmasi QR | `reward.redeem` |

| Role | view | manage | redeem |
|---|:---:|:---:|:---:|
| Owner | ✅ | ✅ | ✅ |
| Manager | ✅ | ✅ | ✅ |
| Staff | ✅ | — | ✅ |

Customer tidak memakai permission tenant: customer hanya bisa meminta/menerbitkan token untuk membership
miliknya sendiri.

## 11. Audit event

`reward.created`, `reward.updated`, `reward.status_changed`, `reward.deleted`, `redemption.requested`,
`redemption.confirmed`, `redemption.fulfilled`, `redemption.cancelled`, `redemption.expired`,
`redemption.token_reissued`. Token mentah tidak pernah masuk metadata audit.

## 12. Command & test

```powershell
php artisan test --filter=Rewards
vendor/bin/pint --test
```

Test Phase 07 mencakup: penukaran staff, QR request/confirm, token kedaluwarsa/terpakai ditolak, idempotensi
confirm ganda, konkurensi stok, stok habis, pembatalan/reversal, mode reset vs deduct, dan serangan token
cross-tenant.
