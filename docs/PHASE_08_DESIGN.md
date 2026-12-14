# Phase 08 Design — Customer Experience & Notifications

Dokumen ini menetapkan scope dan keputusan Phase 08 sebelum implementasi. Scope operasional mengacu pada
`docs/PROMPTS_OPENCODE.md` bagian Phase 08.

## 1. Tujuan

Menyelesaikan UX konsumen (mobile-first) dan menambahkan notifikasi in-app + email, tanpa mengubah perilaku
inti loyalty/transaksi yang sudah stabil di Phase 05–07.

## 2. Scope

### Termasuk

1. **In-app notifications** — tabel `notifications`, model, enum kategori, service pengiriman (in-app + email),
   dan halaman daftar notifikasi.
2. **Notification preferences (privasi)** — kolom JSON `users.notification_preferences`; pengguna dapat
   menyalakan/mematikan email dan in-app per kategori.
3. **Hook notifikasi** ke event bisnis: perubahan status membership, transaksi selesai (earn stamp), penukaran
   dikonfirmasi/diserahkan/dibatalkan/kedaluwarsa, dan stamp kedaluwarsa.
4. **Stamp progress & stamp expiry** pada halaman konsumen (progress bar menuju reward + tanggal kedaluwarsa
   stamp terdekat).
5. **PWA manifest** (install experience) + meta theme-color.
6. **State UX** — empty/loading/error/success, accessibility (label, kontras, keyboard), responsive.
7. **QA checklist manual** untuk smoke test responsive/accessibility.

### Ditunda (Phase 09+ atau khusus)

- Service worker offline caching penuh (di luar feasibility dev environment).
- Push notification (web push).
- Preferensi notifikasi per usaha (hanya global per akun pada phase ini).
- Digest/ringkasan notifikasi.

## 3. Model data

### `notifications`

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint PK | |
| `user_id` | FK `users` | penerima |
| `business_id` | FK `businesses` nullable | konteks usaha (bisa null untuk notifikasi platform) |
| `type` | varchar(120) | kategori enum |
| `title` | varchar(180) | |
| `body` | text nullable | |
| `data` | json nullable | referensi aman (tanpa raw token/ID mentah yang sensitif) |
| `read_at` | datetime nullable | |
| `created_at`/`updated_at` | datetime | |

Index `(user_id, read_at, created_at)`. Sesuai baseline `docs/database_schema.sql`.

### `users.notification_preferences` (JSON)

Bentuk default:

```json
{
  "in_app": ["transaction_completed", "membership_status_changed", "redemption_confirmed",
             "redemption_fulfilled", "redemption_cancelled", "redemption_expired", "stamps_expired"],
  "email":  ["transaction_completed", "membership_status_changed", "redemption_confirmed",
             "redemption_fulfilled", "redemption_cancelled", "redemption_expired", "stamps_expired"]
}
```

Kehadiran kategori di dalam array berarti aktif. Default semua aktif.

## 4. Kategori notifikasi (enum)

| Case | Label | Penerima | Trigger |
|---|---|---|---|
| `transaction_completed` | Transaksi selesai | customer (member) | `TransactionService::complete` memberi stamp |
| `membership_status_changed` | Status member berubah | customer | `MembershipService::changeStatus` / `expireDue` |
| `redemption_confirmed` | Penukaran dikonfirmasi | customer | `RedemptionService` staff/QR confirm |
| `redemption_fulfilled` | Penukaran diserahkan | customer | `RedemptionService::fulfill` |
| `redemption_cancelled` | Penukaran dibatalkan | customer | `RedemptionService::cancel` |
| `redemption_expired` | Penukaran kedaluwarsa | customer | `RedemptionService::expirePending` |
| `stamps_expired` | Stamp kedaluwarsa | customer | `StampExpiryService::expireDue` |

## 5. Service & integrasi

### `NotificationService` (`App\Domain\Notifications`)

- `dispatch(User $recipient, NotificationType $type, string $title, string $body, ?Business $business = null, array $data = []): void`
  - menulis baris `notifications` bila `in_app` aktif,
  - mengirim email (mail channel) bila `email` aktif dan `$recipient->email` ada.
- `markRead(User, Notification)`, `markAllRead(User)` — hanya notifikasi milik pengguna.
- `updatePreferences(User, array): User`.

### Nilai & enums

- `App\Domain\Notifications\Enums\NotificationType` (label + kategori).
- `App\Domain\Notifications\NotificationPreferences` (value object: `wantsInApp`, `wantsEmail`, `toArray`, `defaults`).
- `App\Models\Notification` (model; relasi `user`, `business`; cast `data` array, `read_at` datetime; scope `unread`).
- `App\Notifications\AppNotification` (mailable, extends `Illuminate\Notifications\Notification`, `via = ['mail']`).

### Posisi dispatch

Semua dispatch terjadi **setelah** DB transaction selesai (pola `BusinessInvitationService`), agar pengiriman
email tidak ikut di-rollback dan tidak memblokir commit. `MAIL_MAILER=array` pada test environment sehingga
pengiriman email tidak benar-benar keluar saat test.

## 6. UI

- **Header/sidebar**: item "Notifikasi" dengan badge jumlah belum dibaca; link `/notifications`.
- **`notifications.index`** (Volt): daftar notifikasi, filter unread/all, tandai baca per item, tandai semua baca.
- **`settings.notifications`** (Volt): toggle email/in-app per kategori (privasi).
- **`membership.history`**: pada kartu saldo, tampilkan tanggal kedaluwarsa stamp terdekat.
- **`membership.rewards`**: progress bar saldo menuju biaya tiap reward.
- Aksesibilitas: label/aria pada kontrol, teks kontras, fokus keyboard; responsive mobile-first.

## 7. Keamanan & privasi

- Notifikasi hanya dibaca oleh pemilik `user_id` (policy + query scoped). Tidak ada route resource ID mentah.
- `data` tidak menyimpan raw token/ID sensitif; hanya referensi `member_number`/`redemption_number`/jumlah stamp.
- Body notifikasi menampilkan **nama usaha** sebagai konteks (wajib pada kartu & histori).
- Tidak ada saldo stamp global lintas usaha (tetap per wallet).

## 8. PWA

- `public/manifest.webmanifest` (name, short_name, icons, start_url, display standalone, theme/bg color).
- `<link rel="manifest">` + `<meta name="theme-color">` di `partials/head.blade.php`.
- Service worker offline didefer.

## 9. Test

- `NotificationServiceTest`: in-app dibuat; email dikirim (fake); gating preferensi; mark read hanya milik sendiri.
- `NotificationPreferencesTest`: default + toggle + validasi kategori.
- `NotificationHttpTest`: customer hanya melihat notifikasi sendiri; halaman notifikasi auth; mark read.
- `NotificationIntegrationTest`: trigger event bisnis menghasilkan notifikasi (transaksi, membership, redemption, expiry).
- `StampProgressTest`: progress menuju reward + tanggal kedaluwarsa terdekat.
- Multi-business display: dashboard menampilkan membership lintas usaha dengan konteks nama usaha (assert).
- Redemption flow end-to-end + notifikasi (Phase 07 test diperluas).
- QA checklist manual (`docs/CUSTOMER_UX_CHECKLIST.md`).

## 10. Dokumentasi

- `docs/NOTIFICATIONS.md` (panduan operasional).
- Update `README.md`, `docs/DATABASE.md`, `docs/ERD.md`, `docs/ROLE_PERMISSION_MATRIX.md`, `docs/TECHNICAL_DECISIONS.md`, `docs/PHASE_CHECKLIST.md`.
