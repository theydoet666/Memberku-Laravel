# Onboarding Tenant & Undangan Staff — MEMBERKU

Dokumen ini menjelaskan alur onboarding usaha, pengaturan tenant, undangan staff, dan administrasi platform pada Phase 03. Semua aturan di sini dijaga oleh service, middleware, policy, dan test.

## 1. Ringkasan alur

1. Akun terverifikasi membuka **Daftarkan usaha** (`/businesses/create`).
2. Owner mengisi profil usaha dan memilih kategori aktif.
3. Usaha dibuat dengan status `pending`; pembuat otomatis menjadi `owner` aktif pada `business_users`.
4. Owner melengkapi profil, nomor member, branding, dan logo melalui halaman onboarding.
5. Super admin meninjau usaha di `/platform/businesses` lalu mengaktifkannya.
6. Setelah `active`, owner dapat membuka dashboard operasional dan mengundang staff.
7. Staff menerima tautan undangan, lalu menerima atau menolak. Penerimaan mengaktifkan membership.

## 2. Status usaha

| Status | Arti | Akses owner | Operasi tenant |
|---|---|---|---|
| `pending` | Baru dibuat, menunggu aktivasi | Onboarding & pengaturan saja | Diblokir |
| `active` | Aktif | Penuh sesuai permission | Diizinkan |
| `suspended` | Ditangguhkan super admin | Diblokir total | Diblokir |
| `archived` | Diarsipkan, status final | Diblokir total | Diblokir |

Aturan:

- Hanya **super admin** yang dapat mengubah status usaha.
- Setiap perubahan status dicatat sebagai `business.status_changed` dengan metadata `from`/`to`.
- `archived` bersifat terminal; tidak dapat diaktifkan kembali.
- `pending`, `suspended`, dan `archived` tidak dapat melakukan operasi bisnis. Middleware `business.context` menolak dengan 403.

## 3. Route Phase 03

| Method | Route | Middleware | Akses |
|---|---|---|---|
| GET | `/businesses/create` | `auth`, `verified` | Akun terverifikasi |
| GET | `/onboarding/{business}` | `auth`, `verified`, `onboarding.context` | Owner aktif dari usaha `pending`/`active` |
| GET | `/app/{business}` | `auth`, `verified`, `business.context` | Anggota aktif usaha `active` |
| GET | `/app/{business}/settings` | `auth`, `verified`, `business.context` | Anggota dengan `business.update` |
| GET | `/app/{business}/team` | `auth`, `verified`, `business.context` | Anggota dengan `staff.view` |
| GET | `/invitations/{token}` | `auth`, `verified`, throttled | Akun yang dituju undangan |
| GET | `/platform` | `auth`, `verified`, `super.admin` | Super admin |
| GET | `/platform/businesses` | `auth`, `verified`, `super.admin` | Super admin |
| GET | `/platform/categories` | `auth`, `verified`, `super.admin` | Super admin |

`{business}` selalu di-resolve dari slug melalui route model binding eksplisit (`Route::model`). Ini membuat halaman Volt memiliki binding yang sama dengan controller.

## 4. Onboarding dan pengaturan usaha

Halaman `/onboarding/{business}` dan `/app/{business}/settings` memakai komponen yang sama; perbedaannya hanya konteks dan middleware.

Data yang dapat diubah owner:

- Nama, slug, kategori, deskripsi.
- Email, telepon, alamat.
- Zona waktu dan mata uang.
- Prefix nomor member, panjang angka (3–10), format `{prefix}`/`{number}`.
- Warna brand (`#RRGGBB`).
- Logo: JPG, JPEG, PNG, atau WEBP, maksimal 2 MB.

Aturan keamanan:

- Slug **unik global** (termasuk usaha yang sudah di-soft-delete). Perubahan slug memakai suffix otomatis bila bentrok.
- Logo disimpan pada disk `public` di `business-logos/{business_id}/`. Logo lama dihapus setelah logo baru tersimpan.
- Upload divalidasi sebagai file gambar dengan MIME dan ukuran yang dibatasi, bukan hanya ekstensi.
- Owner tidak dapat mengubah status usaha. Aksi status hanya tersedia di area platform.
- Usaha `suspended`/`archived` tidak dapat diubah, termasuk oleh owner.

## 5. Kategori usaha

- Kategori disimpan di `business_categories` (`name`, `slug`, `description`, `is_active`).
- Delapan kategori awal di-seed oleh migration.
- Hanya super admin yang dapat membuat, mengubah, menonaktifkan, atau menghapus kategori.
- Kategori yang masih dipakai usaha tidak dapat dihapus; gunakan nonaktif agar data lama tetap valid.
- Form pendaftaran hanya menampilkan kategori aktif.

## 6. Undangan staff

Tabel `business_invitations` menyimpan:

- `business_id`, `email`, `role` (`manager`/`staff`), `invited_by`.
- `token_hash` (SHA-256, unik), bukan token mentah.
- `expires_at` (7 hari), `accepted_at`, `declined_at`, `cancelled_at`.

Alur:

1. Owner mengundang akun yang **sudah terdaftar** dan tidak diblokir.
2. Sistem membuat `business_invitation` + membership `invited`, lalu mengirim notifikasi berisi tautan token.
3. Undangan hanya dapat dipakai oleh akun dengan email yang sama.
4. Token bersifat sekali pakai; setelah diterima/ditolak/dibatalkan, hash token dirotasi.
5. Penerimaan mengubah membership menjadi `active` dan mengisi `joined_at`.
6. Undangan kedaluwarsa tidak dapat diterima; owner dapat mengirim ulang dengan token baru.
7. Menonaktifkan staff membatalkan undangan tertunda untuk email tersebut.

Role `owner` tidak dapat diundang. Satu usaha memiliki tepat satu owner pada alur onboarding ini.

Notifikasi memakai mail driver yang dikonfigurasi. Pada environment lokal driver `log` dipakai agar tautan dapat diperiksa tanpa mengirim email nyata.

## 7. Manajemen tim

Halaman `/app/{business}/team`:

- Semua role dengan `staff.view` dapat melihat anggota usaha sendiri.
- Hanya owner (`staff.manage`) yang dapat mengundang, mengubah role, menonaktifkan, mengaktifkan kembali, membatalkan, atau mengirim ulang undangan.
- Role owner tidak dapat diubah atau dinonaktifkan dari halaman ini.
- Semua perubahan dicatat pada `activity_logs` dengan `business_id` tenant terkait.

## 8. Administrasi platform

Super admin memiliki area terpisah:

- `/platform`: ringkasan total akun, usaha, status, dan kategori.
- `/platform/businesses`: daftar dan filter usaha, aktivasi, penangguhan, pengarsipan.
- `/platform/categories`: CRUD kategori.

Super admin **tidak** otomatis memiliki akses operasional tenant. Untuk membuka dashboard usaha, akun tetap harus memiliki `business_users` aktif pada usaha tersebut. Setiap akses area platform dicatat sebagai `platform.admin.access`.

## 9. Audit event Phase 03

| Action | Kapan |
|---|---|
| `business.created` | Usaha baru dibuat |
| `business.profile_updated` | Profil usaha diubah |
| `business.settings_updated` | Nomor member/branding diubah |
| `business.logo_updated` | Logo diganti |
| `business.status_changed` | Super admin mengubah status |
| `business_user.invited` | Undangan dibuat |
| `business_user.invitation_accepted` | Undangan diterima |
| `business_user.invitation_declined` | Undangan ditolak |
| `business_user.invitation_cancelled` | Undangan dibatalkan |
| `business_user.invitation_resent` | Undangan dikirim ulang |
| `business_user.role_changed` | Role staff diubah |
| `business_user.deactivated` | Akses staff dinonaktifkan |
| `business_user.reactivated` | Akses staff diaktifkan kembali |
| `business_category.created/updated/status_changed/deleted` | Perubahan kategori oleh super admin |

Metadata audit tidak boleh memuat password, token mentah, session, atau data pribadi berlebihan.

## 10. Verifikasi

```powershell
php artisan test tests/Feature/Tenant tests/Feature/Platform
vendor/bin/pint --test
npm run build
```

Cakupan test Phase 03:

- CRUD usaha dan slug unik per role.
- Isolasi lintas tenant pada onboarding, settings, tim, dan dashboard.
- Usaha `pending`/`suspended`/`archived` diblokir dari operasi.
- Otorisasi undangan (owner vs manager/staff), token hashed, sekali pakai, kedaluwarsa, dan kepemilikan email.
- Validasi tipe/ukuran logo dan pembersihan file lama.
- CRUD kategori dan status usaha oleh super admin.
