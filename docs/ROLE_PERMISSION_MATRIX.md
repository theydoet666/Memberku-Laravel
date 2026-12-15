# Role & Permission Matrix — MEMBERKU

Dokumen ini mengikat implementasi Phase 02–04. Perubahan matrix harus disertai migration/test yang sesuai.

## 1. Prinsip

1. **Tidak ada role tenant global.** Role staff disimpan per usaha pada `business_users.role`.
2. Satu akun dapat menjadi staff di beberapa usaha dengan role berbeda. Role pada usaha A tidak berlaku pada usaha B.
3. **Customer bukan role tenant.** Customer adalah akun tanpa `business_users` aktif; profil customer disimpan di `customer_profiles`.
4. **Super admin adalah role platform**, disimpan terpisah di `users.platform_role`, bukan role tenant.
5. Permission dihitung dari role tenant di server. Client tidak boleh mengirim `business_id`, role, atau permission final.
6. Semua akses resource tenant melewati: middleware konteks → policy → query scoped. Service bisnis dapat menambah pemeriksaan authorization sebagai defense in depth.
7. Super admin **tidak** otomatis mendapat akses operasional tenant. Super admin harus tetap memiliki `business_users` aktif untuk masuk konteks usaha.

## 2. Role platform

| Role | Penyimpanan | Akses | Audit |
|---|---|---|---|
| `super_admin` | `users.platform_role` | Route `/platform` melalui middleware `super.admin` | Setiap akses route platform dicatat sebagai `platform.admin.access` |

Tidak ada `Gate::before` untuk super admin. Jalur platform harus eksplisit.

Promosi akun lokal:

```powershell
php artisan memberku:promote-super-admin alamat@email.test
```

## 3. Role tenant

| Role | Cakupan | Karakteristik |
|---|---|---|
| `owner` | Satu usaha | Semua permission tenant, termasuk kelola staff, pengaturan usaha, dan onboarding saat status `pending` |
| `manager` | Satu usaha | Operasional penuh, audit, laporan; tidak dapat mengelola staff atau pengaturan usaha |
| `staff` | Satu usaha | Operasional harian: customer, membership, transaksi, penukaran reward; tidak dapat void, kelola reward, audit, atau staff |

Satu usaha memiliki tepat satu `owner` pada alur onboarding. Role `owner` tidak dapat diundang melalui `business_invitations`.

## 4. Permission matrix

| Permission | Owner | Manager | Staff |
|---|:---:|:---:|:---:|
| `business.view` | ✅ | ✅ | ✅ |
| `business.update` | ✅ | — | — |
| `staff.view` | ✅ | ✅ | ✅ |
| `staff.manage` | ✅ | — | — |
| `customer.view` | ✅ | ✅ | ✅ |
| `customer.manage` | ✅ | ✅ | ✅ |
| `membership.view` | ✅ | ✅ | ✅ |
| `membership.manage` | ✅ | ✅ | ✅ |
| `loyalty.view` | ✅ | ✅ | ✅ |
| `loyalty.manage` | ✅ | ✅ | — |
| `transaction.view` | ✅ | ✅ | ✅ |
| `transaction.create` | ✅ | ✅ | ✅ |
| `transaction.void` | ✅ | ✅ | — |
| `reward.view` | ✅ | ✅ | ✅ |
| `reward.manage` | ✅ | ✅ | — |
| `reward.redeem` | ✅ | ✅ | ✅ |
| `report.view` | ✅ | ✅ | — |
| `report.export` | ✅ | ✅ | — |
| `setting.view` | ✅ | ✅ | ✅ |
| `setting.manage` | ✅ | — | — |
| `audit.view` | ✅ | ✅ | — |
| `billing.view` | ✅ | ✅ | — |

Sumber kode: `app/Domain/Tenant/Enums/BusinessRole.php` dan `app/Domain/Tenant/Enums/Permission.php`.

## 5. Status keanggotaan

| Status | Arti | Akses tenant |
|---|---|---|
| `invited` | Diundang, belum menerima | Tidak |
| `active` | Aktif | Ya, jika usaha berstatus `active` |
| `inactive` | Dinonaktifkan | Tidak |

Status usaha juga diperiksa: `suspended` dan `archived` diblokir total. Usaha `pending` hanya boleh diakses owner melalui area onboarding; operasi tenant baru aktif setelah status `active`.

Undangan staff memakai token acak yang disimpan sebagai hash SHA-256, berlaku 7 hari, dan sekali pakai. Penerimaan undangan mengaktifkan `business_users`; penolakan/pembatalan menghapus membership `invited` dan merotasi token.

## 6. Enforcement berlapis

| Lapisan | Lokasi | Fungsi |
|---|---|---|
| Route auth | `routes/web.php` | `auth` + `verified` untuk dashboard, tenant, platform |
| Account status | `EnsureAccountIsActive` | Blokir sesi akun `blocked` |
| Tenant context | `ResolveBusinessContext` + `BusinessContextResolver` | Validasi `business_users` aktif pada usaha `active`; simpan usaha di session sebagai hint saja |
| Onboarding context | `ResolveOnboardingContext` | Hanya owner aktif pada usaha `pending`/`active`; `suspended`/`archived` ditolak |
| Platform context | `EnsureSuperAdmin` | Hanya `platform_role = super_admin`, tercatat di audit |
| Subscription status | `EnsureBusinessSubscription` | Blokir route operasional saat langganan `suspended`/`cancelled`/`expired`; billing tetap terbuka |
| Plan entitlement | `EnsurePlanFeature` | Blokir route fitur yang tidak ada pada paket tenant |
| Policy | `BusinessPolicy`, `BusinessUserPolicy`, `LoyaltyProgramPolicy`, `MembershipPolicy`, `TransactionPolicy`, `LoyaltyRewardPolicy`, `RewardRedemptionPolicy`, `BusinessSubscriptionPolicy` | Authorization per resource |
| Query scoping | `BusinessContext::owns()` + route binding | Resource tenant lain → 403/404, bukan data |
| Service | `BusinessService`, `BusinessUserService`, `BusinessInvitationService` | Pemeriksaan status usaha + policy sebelum perubahan profil, role, undangan, dan status |
| Database | unique `(business_id, user_id)`, unique `businesses.slug`, unique `business_invitations.token_hash` | Cegah duplikasi membership, slug global, dan token ganda |

## 7. Audit event minimal

| Action | Kapan |
|---|---|
| `auth.login` | Login berhasil |
| `auth.logout` | Logout |
| `business.created` | Usaha baru dibuat |
| `business.profile_updated` | Profil usaha diubah |
| `business.settings_updated` | Nomor member/branding diubah |
| `business.logo_updated` | Logo usaha diganti |
| `business.status_changed` | Super admin mengubah status usaha |
| `business_user.invited` | Undangan staff dibuat |
| `business_user.invitation_accepted` | Undangan diterima |
| `business_user.invitation_declined` | Undangan ditolak |
| `business_user.invitation_cancelled` | Undangan dibatalkan |
| `business_user.invitation_resent` | Undangan dikirim ulang |
| `business_user.role_changed` | Role tenant berubah (metadata `from`/`to`) |
| `business_user.deactivated` | Akses staff dinonaktifkan |
| `business_user.reactivated` | Akses staff diaktifkan kembali |
| `business_category.created/updated/status_changed/deleted` | CRUD kategori oleh super admin |
| `platform.admin.access` | Setiap akses route platform |
| `platform.super_admin.promoted` | Promosi super admin via CLI |
| `membership.joined` | Customer bergabung menjadi member (metadata `source`, `member_number`, `card_id`) |
| `membership.status_changed` | Status membership berubah (metadata `from`, `to`, `reason`) |
| `customer.profile_updated` | Profil customer diubah (birth date, gender, alamat, consent) |
| `loyalty.program_created` | Program loyalitas dibuat |
| `loyalty.program_updated` | Pengaturan program diubah |
| `loyalty.program_status_changed` | Status program berubah (metadata `from`, `to`) |
| `loyalty.program_deleted` | Program draf dihapus |
| `loyalty.rule_created` | Aturan stamp ditambahkan |
| `loyalty.rule_updated` | Aturan stamp diubah |
| `loyalty.rule_deleted` | Aturan stamp dihapus |
| `transaction.created` | Draf transaksi dibuat |
| `transaction.updated` | Draf transaksi diubah |
| `transaction.completed` | Transaksi selesai dan stamp dihitung |
| `transaction.voided` | Transaksi di-void dan stamp dibalik |
| `transaction.refunded` | Refund dicatat dan stamp disesuaikan |
| `transaction.reversal_blocked` | Reversal ditolak karena stamp sudah dipakai |
| `loyalty.stamps_adjusted` | Penyesuaian stamp manual |
| `loyalty.stamps_expired` | Lot stamp kedaluwarsa |
| `loyalty.wallet_reconciled` | Saldo wallet diselaraskan dengan ledger |
| `reward.created` | Reward draf dibuat |
| `reward.updated` | Pengaturan reward diubah |
| `reward.status_changed` | Status reward berubah (metadata `from`, `to`) |
| `reward.deleted` | Reward draf dihapus |
| `redemption.requested` | Customer meminta penukaran QR |
| `redemption.confirmed` | Penukaran dikonfirmasi (metadata `stamps_charged`, `mode`, `channel`) |
| `redemption.fulfilled` | Penukaran diserahkan ke customer |
| `redemption.cancelled` | Penukaran dibatalkan (metadata `stamps_restored`, `reason`) |
| `redemption.expired` | Penukaran pending kedaluwarsa |
| `redemption.token_reissued` | Token QR diterbitkan ulang |
| `report.export_requested` | Permintaan export laporan dibuat |
| `report.export_completed` | Export CSV selesai dibuat |
| `membership.imported` | Import member CSV dijalankan (ringkasan jumlah saja) |

Metadata audit tidak boleh memuat password, raw token QR, session, OTP, atau data pribadi berlebihan.

## 8. Batas Phase 05

- Onboarding, pengaturan tenant, tim, undangan staff, area platform, customer profile, membership (join, nomor member, status + histori, kartu + QR), dan program loyalitas + aturan stamp sudah tersedia.
- Role `owner` tidak dapat diundang atau dinonaktifkan; kepemilikan tunggal dijaga service.
- Status usaha hanya dapat diubah super admin dan selalu diaudit.
- `loyalty.view` membuka daftar dan detail program untuk owner, manager, dan staff. `loyalty.manage` (owner/manager) diperlukan untuk CRUD program, aturan, dan perubahan status; service memeriksa ulang izin ini.
- Permission `transaction`, `reward`, dan `report` baru berupa matrix; implementasi fitur mengikuti phase masing-masing.
- Kartu digital menampilkan identitas member saja; saldo stamp, riwayat transaksi, dan reward belum tersedia (Phase 06+).

## 9. Batas Phase 06

- Transaksi manual dilayani `TransactionService`; staff dengan `transaction.create` dapat membuat draf dan menyelesaikan transaksi.
- Void/refund memerlukan `transaction.void` (owner/manager). Staff hanya dapat melihat transaksi.
- Customer hanya dapat membuka riwayat membership miliknya pada `/my/memberships/{membership}/history`.
- Wallet, ledger, expiry, adjustment, dan reconciliation sudah aktif; reward/redemption tetap Phase 07.
- Resource transaksi tenant lain menghasilkan 404; aksi tulis memeriksa izin dan kepemilikan usaha di service.

## 10. Batas Phase 07

- `reward.view` untuk owner/manager/staff; `reward.manage` hanya owner/manager (CRUD + status); `reward.redeem` owner/manager/staff untuk menukar dan mengonfirmasi QR.
- Customer meminta penukaran QR dan melihat/menerbitkan ulang token hanya untuk membership miliknya (`/my/memberships/{membership}/rewards`); konfirmasi token hanya oleh staff tenant yang sama.
- Token QR disimpan sebagai hash SHA-256, berlaku 2 menit, sekali pakai, dan tidak pernah masuk audit.
- Reward/penukaran tenant lain menghasilkan 404; service memeriksa ulang izin dan kepemilikan usaha.

## 11. Batas Phase 08

- Notifikasi in-app + email hanya dikirim ke **customer** sebagai efek samping event bisnis (transaksi selesai, status membership, penukaran, stamp kedaluwarsa); tidak ada izin khusus staff untuk mengirim notifikasi manual.
- Customer hanya dapat melihat/menandai baca notifikasi miliknya sendiri (`NotificationPolicy` + query scoped `user_id`); tidak ada route resource dengan ID mentah.
- Preferensi notifikasi (`/settings/notifications`) hanya untuk akun terverifikasi; bersifat global per akun, bukan per usaha.
- Tidak ada role tenant baru; notifikasi bukan sumber authorization.

## 12. Batas Phase 09

- `report.view` (`owner`, `manager`) membuka laporan analitik, stok reward, dan rekonsiliasi wallet–ledger (`/app/{business}/reports`). `report.export` (`owner`, `manager`) diperlukan untuk membuat dan mengunduh queued CSV export (`ReportExportPolicy`).
- `audit.view` (`owner`, `manager`) membuka audit log usaha (`/app/{business}/audit`) yang bersifat hanya-baca dan terisolasi per tenant; `staff` ditolak 403.
- `/platform/audit` hanya dapat diakses `super_admin` melalui middleware `super.admin`.
- Import member CSV (`/app/{business}/members/import`) memerlukan `membership.manage` dan hanya mendaftarkan akun yang sudah terdaftar secara idempoten.
