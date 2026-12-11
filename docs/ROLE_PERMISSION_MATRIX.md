# Role & Permission Matrix — MEMBERKU

Dokumen ini mengikat implementasi Phase 02. Perubahan matrix harus disertai migration/test yang sesuai.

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
| `owner` | Satu usaha | Semua permission tenant, termasuk kelola staff dan pengaturan usaha |
| `manager` | Satu usaha | Operasional penuh, audit, laporan; tidak dapat mengelola staff atau pengaturan usaha |
| `staff` | Satu usaha | Operasional harian: customer, membership, transaksi, penukaran reward; tidak dapat void, kelola reward, audit, atau staff |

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

Sumber kode: `app/Domain/Tenant/Enums/BusinessRole.php` dan `app/Domain/Tenant/Enums/Permission.php`.

## 5. Status keanggotaan

| Status | Arti | Akses tenant |
|---|---|---|
| `invited` | Diundang, belum menerima | Tidak |
| `active` | Aktif | Ya, jika usaha berstatus `active` |
| `inactive` | Dinonaktifkan | Tidak |

Status usaha juga diperiksa: `pending`, `suspended`, dan `archived` tidak dapat dipakai untuk operasi tenant.

## 6. Enforcement berlapis

| Lapisan | Lokasi | Fungsi |
|---|---|---|
| Route auth | `routes/web.php` | `auth` + `verified` untuk dashboard, tenant, platform |
| Account status | `EnsureAccountIsActive` | Blokir sesi akun `blocked` |
| Tenant context | `ResolveBusinessContext` + `BusinessContextResolver` | Validasi `business_users` aktif pada usaha aktif; simpan usaha di session sebagai hint saja |
| Platform context | `EnsureSuperAdmin` | Hanya `platform_role = super_admin`, tercatat di audit |
| Policy | `BusinessPolicy`, `BusinessUserPolicy` | Authorization per resource |
| Query scoping | `BusinessContext::owns()` + route binding | Resource tenant lain → 404, bukan data |
| Service | `BusinessUserService` | Pemeriksaan policy sebelum perubahan role/invite/nonaktif |
| Database | unique `(business_id, user_id)` | Cegah duplikasi membership staff |

## 7. Audit event minimal

| Action | Kapan |
|---|---|
| `auth.login` | Login berhasil |
| `auth.logout` | Logout |
| `business_user.invited` | Undangan staff dibuat |
| `business_user.role_changed` | Role tenant berubah (metadata `from`/`to`) |
| `business_user.deactivated` | Akses staff dinonaktifkan |
| `platform.admin.access` | Setiap akses route platform |
| `platform.super_admin.promoted` | Promosi super admin via CLI |

Metadata audit tidak boleh memuat password, raw token QR, session, OTP, atau data pribadi berlebihan.

## 8. Batas Phase 02

- UI invite/terima undangan, CRUD staff, dan onboarding tenant penuh dikerjakan pada Phase 03.
- Service `BusinessUserService` sudah menyediakan invite/change role/deactivate + audit agar Phase 03 tinggal menambah UI dan alur email.
- Permission `customer`, `membership`, `loyalty`, `transaction`, `reward`, `report`, `setting`, `audit` baru berupa matrix; implementasi fitur mengikuti phase masing-masing.
