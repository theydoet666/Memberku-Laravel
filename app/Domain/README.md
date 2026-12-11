# Domain Layer

Modular monolith MEMBERKU. Setiap folder adalah batas domain, bukan microservice.

| Domain | Tanggung jawab |
|---|---|
| `Identity` | Akun global, profil konsumen, autentikasi pendukung |
| `Platform` | Super admin, kategori usaha, audit platform |
| `Tenant` | Usaha, staff/role, pengaturan tenant |
| `Membership` | Membership per usaha, status history, kartu digital |
| `Loyalty` | Program, stamp rules, wallet, ledger, expiry |
| `Transactions` | Transaksi, item, stamp engine |
| `Rewards` | Reward, redemption, token QR |
| `Notifications` | Notifikasi in-app/email |
| `Reporting` | Laporan, export, rekonsiliasi |
| `Audit` | Activity log dan audit viewer |

## Aturan

1. Controller/Livewire component tipis: authorize → validate → action → response.
2. Business logic ada di Action/Service, bukan di controller atau Blade.
3. Query tenant wajib memakai konteks usaha yang tervalidasi; jangan percaya `business_id` dari client.
4. Perubahan stamp/redemption wajib berada dalam DB transaction dengan row lock.
5. Jangan menambahkan abstraksi lintas domain sebelum ada kebutuhan nyata.

Phase 02 mengisi `Identity` (enum, listener), `Tenant` (enum, business context, service), dan `Audit` (activity logger). Domain lain diisi pada phase fitur terkait.
