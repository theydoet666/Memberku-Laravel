# Membership — MEMBERKU (Phase 04)

Dokumen ini menjelaskan alur customer & membership Phase 04: profil customer, join membership, nomor member, status membership + histori, kartu digital, dan QR identitas.

## 1. Model data

### `memberships`
| Kolom | Tipe | Keterangan |
|---|---|---|
| `business_id` | FK `businesses` | Tenant |
| `customer_id` | FK `users` | Akun global customer (bukan `customer_profiles`) |
| `member_number` | string(100) | Nomor member unik per usaha |
| `status` | enum | `pending`, `active`, `suspended`, `expired`, `cancelled` |
| `source` | enum | `self_signup`, `staff`, `import`, `admin` |
| `joined_at` | timestamp | Tanggal bergabung |
| `expires_at` | timestamp nullable | Batas berlaku (untuk kedaluwarsa otomatis) |
| `created_by` | FK `users` nullable | Pencatat (staff/admin) |
| `notes` | text nullable | Catatan/alasan status |

- Unique `(business_id, customer_id)` — satu customer satu membership per usaha.
- Unique `(business_id, member_number)` — nomor member unik per usaha.

### `membership_status_histories`
Append-only. Menyimpan `from_status`, `to_status`, `reason`, `changed_by`, `created_at`. Tidak ada `updated_at`; histori tidak pernah dihapus.

### `membership_cards`
Satu kartu per membership (unique `membership_id`). `public_code` disimpan **terenkripsi** (Laravel `encrypted` cast) agar kartu dapat dirender ulang; `public_code_hash` (SHA-256) unik per business untuk lookup cepat. `issued_at` / `revoked_at`.

### `businesses.member_number_sequence`
Counter atomik untuk generator nomor member per tenant, di-increment di dalam transaksi dengan row lock.

## 2. Aturan bisnis

- **Join idempotent.** `MembershipService::join()` mengunci baris business (`lockForUpdate`), memeriksa `(business_id, customer_id)`, dan mengembalikan membership yang ada tanpa membuat duplikat atau nomor baru.
- **Nomor member** memakai format tenant `{prefix}-{number}` (prefix/padding/format dari pengaturan usaha), unik per usaha. `member_number_sequence` di-increment atomik dan di-retry bila bentrok.
- **Customer dapat join banyak usaha**, tetapi hanya satu membership per usaha.
- **Join oleh staff** (`joinByStaff`) hanya untuk akun yang **sudah terdaftar** (email/nomor HP exact match); tidak membuat akun baru dan tidak membocorkan profil akun non-member.
- **Status transisi** (lihat di bawah) tervalidasi ketat; alasan wajib untuk `suspended`/`expired`/`cancelled`. Customer tidak dapat mengubah status; hanya role dengan `membership.manage`.
- **Kedaluwarsa otomatis** oleh command `memberku:expire-memberships` (dijadwalkan harian pukul 00:05).

## 3. Status dan transisi

| Dari | Boleh ke |
|---|---|
| `pending` | `active`, `cancelled` |
| `active` | `suspended`, `expired`, `cancelled` |
| `suspended` | `active`, `cancelled` |
| `expired` | `active`, `cancelled` |
| `cancelled` | — (terminal) |

Setiap perubahan menulis `membership_status_histories` dan audit `membership.status_changed`.

## 4. Route dan UI

| Route | Akses | Keterangan |
|---|---|---|
| `GET /join/{business:slug}` | Auth + verified | Halaman join publik; menampilkan membership existing bila sudah member |
| `GET /app/{business}/members` | `membership.view` | Daftar + pencarian member (nama/email/HP/nomor), form daftar staff-existing, link + QR join |
| `GET /app/{business}/members/scan` | `membership.view` | Input/scan kode QR identitas, lookup scoped tenant |
| `GET /app/{business}/members/{membership}` | Staff tenant yang sama | Detail member + ubah status + histori |
| `GET /my/memberships/{membership}` | Pemilik membership | Kartu member digital + QR identitas |
| `GET /dashboard` | Auth + verified | Dashboard akun terpadu: profil, membership customer, usaha staff |
| `GET /settings/profile` | Auth | Profil customer (birth date, gender, alamat, consent) |

`/dashboard` tidak lagi me-redirect staff ke dashboard usaha secara otomatis; staff tetap mendapat tombol/link untuk membuka dashboard usahanya.

## 5. QR identitas

- Token kartu: `random_bytes(32)` di-encode base64url, disimpan terenkripsi; hash SHA-256 untuk lookup.
- QR berisi kode opaque, **bukan ID berurutan**.
- QR identitas hanya untuk **lookup member**; tidak memberi stamp/reward.
- Lookup (`findByIdentityCode`) selalu scoped ke `business_id` aktif; kode dari tenant lain → tidak ditemukan.
- Render QR server-side memakai `bacon/bacon-qr-code`.

## 6. Keamanan & audit

- Semua route staff memakai `business.context`; resource tenant lain → 404.
- Route customer memakai query `customer_id = auth()->id()` (kartu hanya milik pemiliknya).
- Rate limit `throttle:20,1` pada halaman join.
- Audit: `membership.joined`, `membership.status_changed`, `customer.profile_updated`.
- Token mentah tidak pernah masuk log/audit.

## 7. Test

- `MembershipServiceTest` — join idempotent, multi-tenant, nomor unik/format, joinByStaff, transisi status + histori, expiry, QR lookup tenant-bound, stabilitas kode kartu.
- `MembershipHttpTest` — akses route, isolasi cross-tenant, kartu privat, join page, dashboard terpadu.

## 8. Batas Phase 04

Loyalty program, aturan stamp, transaksi, reward, dan laporan belum dimulai (Phase 05+). Kartu digital saat ini menampilkan identitas saja; saldo stamp dan riwayat menyusul.
