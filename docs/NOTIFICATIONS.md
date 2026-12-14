# Notifications — MEMBERKU

Dokumen ini menjelaskan operasional notifikasi in-app dan email (Phase 08). Cakupan teknis lengkap ada di
[`PHASE_08_DESIGN.md`](PHASE_08_DESIGN.md) dan keputusan implementasi di [`TECHNICAL_DECISIONS.md`](TECHNICAL_DECISIONS.md).

## 1. Ringkasan

Setiap event bisnis yang berdampak pada customer memicu **notifikasi in-app** (baris di tabel `notifications`)
dan, bila diaktifkan, **email**. Customer mengelola preferensi per kategori di halaman pengaturan, dan melihat
riwayat notifikasi di halaman daftar.

Tujuan: memberi umpan balik tepat waktu soal stamp, penukaran, dan status keanggotaan, tanpa membebani
transaksi inti yang sudah stabil di Phase 05–07.

## 2. Kategori notifikasi

| Case | Label | Penerima | Trigger |
|---|---|---|---|
| `transaction_completed` | Transaksi selesai | customer (member) | `TransactionService::complete` memberi stamp |
| `membership_status_changed` | Status keanggotaan berubah | customer | `MembershipService::changeStatus` / `expireDue` |
| `redemption_confirmed` | Penukaran dikonfirmasi | customer | `RedemptionService` staff/QR confirm |
| `redemption_fulfilled` | Penukaran diserahkan | customer | `RedemptionService::fulfill` |
| `redemption_cancelled` | Penukaran dibatalkan | customer | `RedemptionService::cancel` |
| `redemption_expired` | Penukaran kedaluwarsa | customer | `RedemptionService::expirePending` |
| `stamps_expired` | Stamp kedaluwarsa | customer | `StampExpiryService::expireDue` |

Semua notifikasi hanya dikirim ke **customer terkait** (pemilik membership/wallet), bukan ke staff/owner.

## 3. Preferensi (privasi)

Preferensi disimpan di kolom JSON `users.notification_preferences`:

```json
{
  "in_app": ["transaction_completed", "membership_status_changed", "redemption_confirmed",
             "redemption_fulfilled", "redemption_cancelled", "redemption_expired", "stamps_expired"],
  "email":  ["transaction_completed", "membership_status_changed", "redemption_confirmed",
             "redemption_fulfilled", "redemption_cancelled", "redemption_expired", "stamps_expired"]
}
```

- Kehadiran kategori di dalam array berarti **aktif**. Default semua aktif untuk kedua kanal.
- Bila array kosong/tidak ada, kanal tersebut nonaktif untuk semua kategori (fallback default hanya untuk nilai `null`).
- Customer mengelola preferensi di **Pengaturan → Notifikasi** (`/settings/notifications`).
- Preferensi berlaku global per akun (belum per usaha).

## 4. Data yang disimpan

Tabel `notifications` menyimpan `title`, `body`, `type`, dan `data` (JSON). `data` **tidak pernah** memuat
raw token/ID sensitif; hanya referensi aman seperti:

- `member_number` (nomor member)
- `redemption_number` (nomor penukaran)
- `transaction_number` (nomor transaksi)
- `stamps`, `stamps_charged`, `stamps_restored` (jumlah stamp)

Body notifikasi selalu menyertakan **nama usaha** sebagai konteks (wajib, agar customer tahu dari usaha mana).

## 5. Halaman & UI

- **Sidebar/header**: item "Notifikasi" dengan badge jumlah belum dibaca.
- **`/notifications`** (`notifications.index`): daftar notifikasi, filter `Belum dibaca` / `Semua`, tandai baca per item, tandai semua baca.
- **`/settings/notifications`** (`settings.notifications`): toggle email/in-app per kategori.
- **`membership.history`**: kartu saldo menampilkan tanggal kedaluwarsa stamp terdekat.
- **`membership.rewards`**: progress bar saldo menuju biaya tiap reward.

## 6. Keamanan

- Notifikasi hanya dapat dibaca/diubah oleh pemilik `user_id` (`NotificationPolicy` + query scoped + route binding).
- Tidak ada route resource dengan ID mentah; binding memakai `Route::model('notification', ...)`.
- `data` dan body tidak memuat token mentah (QR/redemption) atau ID sensitif.

## 7. Command & schedule

Tidak ada command baru. Pengiriman notifikasi terjadi sebagai efek samping dari event bisnis yang sudah ada:

- Transaksi selesai → `memberku` flow transaksi.
- Status membership / kedaluwarsa → `memberku:expire-memberships` (harian).
- Stamp kedaluwarsa → `memberku:expire-stamps` (harian).
- Penukaran kedaluwarsa → `memberku:expire-redemptions` (tiap menit).

## 8. Batas Phase 08

- Service worker offline caching penuh ditunda (PWA hanya manifest + theme-color).
- Push notification (web push) belum ada.
- Preferensi per usaha belum ada (hanya global per akun).
- Digest/ringkasan notifikasi belum ada.
