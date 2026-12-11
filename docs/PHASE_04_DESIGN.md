# Desain Phase 04 — Customer & Membership

Status: disetujui 11 Desember 2026.

## 1. Skema data

### `memberships`
- `id`
- `business_id` → `businesses.id` (cascade)
- `customer_id` → `users.id` (cascade)
- `member_number` (string 64)
- `status` enum: `pending`, `active`, `suspended`, `expired`, `cancelled`
- `source` enum: `self_signup`, `staff`, `import`, `admin`
- `joined_at` timestamp
- `expires_at` nullable timestamp
- `created_by` → `users.id` nullable
- `notes` nullable text
- timestamps
- Unique `(business_id, customer_id)`, unique `(business_id, member_number)`
- Index `(business_id, status)`

### `membership_status_histories`
- `id`, `business_id`, `membership_id`, `from_status` nullable, `to_status`, `reason` nullable, `changed_by` nullable, `created_at` saja (append-only).

### `membership_cards`
- `id`, `business_id`, `membership_id` unique, `public_code` (encrypted), `public_code_hash` char(64), `issued_at`, `revoked_at` nullable, timestamps.
- Unique `(business_id, public_code_hash)`.

### Perubahan `businesses`
- `member_number_sequence` unsigned bigint default 0 untuk generator nomor member atomik.

## 2. Service

`App\Domain\Membership\MembershipService`
- `join(Business $business, User $customer, string $source, ?User $actor): Membership`
  - DB transaction + `lockForUpdate()` pada business.
  - Cari membership existing `(business_id, customer_id)`; jika ada, kembalikan tanpa membuat duplikat.
  - Increment `member_number_sequence`, format nomor memakai prefix/padding/format tenant, retry jika bentrok.
  - Buat membership `active`, histori awal, kartu identitas, audit.
- `joinByStaff(Business $business, User $actor, string $identifier): Membership`
  - Cari akun existing via email atau nomor HP exact match; tolak jika tidak ada.
  - Tidak mengembalikan profil akun non-member.
  - Delegasi ke `join()` dengan source `staff`.
- `changeStatus(Business $business, Membership $membership, MembershipStatus $status, User $actor, ?string $reason): Membership`
  - Validasi tenant, izin `membership.manage`, transisi status, alasan wajib untuk `suspended`/`expired`/`cancelled`.
  - Tulis histori + audit.
- `findByIdentityCode(Business $business, string $code): ?Membership`
  - Hash kode, cari kartu dengan `business_id` aktif; kode tenant lain → null.
- `expireDue(): int`
  - Tandai membership `active` dengan `expires_at <= now()` menjadi `expired` + histori sistem.

`App\Domain\Membership\QrCodeService`
- Render SVG/Data URI memakai `bacon/bacon-qr-code`.

## 3. Status dan transisi

| Dari | Boleh ke |
|---|---|
| `pending` | `active`, `cancelled` |
| `active` | `suspended`, `expired`, `cancelled` |
| `suspended` | `active`, `cancelled` |
| `expired` | `active`, `cancelled` |
| `cancelled` | — (terminal) |

Customer tidak dapat mengubah status. Role dengan `membership.manage` dapat mengubah status.

## 4. Route dan UI

| Route | Akses |
|---|---|
| `GET /join/{business:slug}` | Auth + verified; halaman join publik usaha |
| `POST` via Livewire | Join idempotent |
| `GET /app/{business}/members` | `customer.view` + `membership.view` |
| `GET /app/{business}/members/{membership}` | Staff tenant yang sama |
| `GET /app/{business}/members/scan` | Staff dengan izin membership |
| `GET /dashboard` | Dashboard akun terpadu (profil, usaha staff, membership customer) |
| `GET /my/memberships/{membership}` | Pemilik membership saja |
| `GET /settings/profile` | Profil customer (nama, telepon, birth date, gender, alamat, consent) |

- `/dashboard` tidak lagi auto-redirect staff ke dashboard usaha; ditampilkan tombol “Buka dashboard usaha”.
- Halaman staff members menampilkan link + QR join usaha.

## 5. QR & kartu

- Token kartu: `random_bytes(32)` base64url, disimpan terenkripsi; hash SHA-256 untuk lookup.
- QR berisi kode opaque, bukan ID berurutan.
- QR identitas hanya untuk lookup member; tidak memberi stamp/reward.
- Kartu menampilkan logo, warna brand, nama usaha, nama customer, nomor member, status, tanggal join, dan QR.
- Scan staff memakai input kode; lookup selalu scoped ke tenant aktif.

## 6. Keamanan dan audit

- Semua route staff memakai `business.context`; resource tenant lain → 404.
- Route customer memakai query `customer_id = auth()->id()`.
- Rate limit pada join dan scan.
- Audit: `membership.created`, `membership.joined`, `membership.status_changed`, `membership.card_issued`, `customer.profile_updated`.
- Token mentah tidak pernah masuk audit/log.

## 7. Test

- Unique membership per tenant.
- Customer yang sama dapat join beberapa tenant.
- Duplicate join idempotent (tidak menambah baris/nomor baru).
- Nomor member unik per tenant dan mengikuti format.
- Otorisasi perubahan status + histori.
- QR lookup tenant-bound.
- Cross-tenant privacy (staff dan customer).
- Kartu digital dibuat dan dapat dirender ulang.
- Expiry command.

## 8. Dokumentasi

- `docs/MEMBERSHIP.md` (alur customer, staff, QR, status).
- Update README, ERD, DATABASE, ROLE_PERMISSION_MATRIX, TECHNICAL_DECISIONS, PHASE_CHECKLIST.
