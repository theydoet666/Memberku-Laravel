# Platform Operations — MEMBERKU

Dokumen ini menjelaskan paket SaaS, status langganan, kuota tenant, entitlement fitur, monitoring platform, dan alur operasional Super Admin.

## 1. Konsep

- Satu usaha memiliki tepat satu baris `business_subscriptions` (unique `business_id`).
- Setiap perubahan penting dicatat pada `subscription_events` yang bersifat append-only.
- Pemakaian kuota dihitung dari data live (staff, member, program) dan counter periode untuk volume transaksi (`subscription_usage_counters`).
- Billing bersifat **provider-agnostic**. Belum ada penyedia pembayaran yang dipilih; tidak ada API key, webhook, atau penagihan otomatis yang diaktifkan.

## 2. Paket (`subscription_plans`)

Kolom utama:

| Kolom | Arti |
|---|---|
| `code` | Kode unik paket (huruf kecil, angka, tanda hubung) |
| `price_amount`, `currency`, `billing_interval` | Harga dan interval (`monthly`/`yearly`) |
| `trial_days` | Lama masa percobaan untuk tenant baru |
| `staff_limit`, `member_limit`, `program_limit`, `monthly_transaction_limit` | Batas kuota; `NULL` = tanpa batas |
| `features` | JSON daftar fitur yang tersedia |
| `is_active`, `is_default`, `sort_order` | Kontrol operasional dan urutan tampilan |

Fitur yang dikenal (`App\Domain\Platform\Enums\PlanFeature`): `loyalty`, `rewards`, `reports`, `audit`, `import`, `export`.

Seed migration menyediakan tiga paket awal: **Starter** (default, semua fitur), **Growth**, dan **Scale** (tanpa batas kuota). Paket default tidak dapat dinonaktifkan atau dilepas status default-nya.

## 3. Status langganan

`App\Domain\Platform\Enums\SubscriptionStatus`:

| Status | Akses operasional | Arti |
|---|---|---|
| `trial` | Ya | Masa percobaan tenant baru |
| `active` | Ya | Langganan aktif |
| `past_due` | Ya (masa tenggang) | Periode berakhir, pembayaran belum dikonfirmasi |
| `suspended` | Tidak | Akses operasional diblokir |
| `cancelled` | Tidak | Dibatalkan pada akhir periode |
| `expired` | Tidak | Trial/periode berakhir tanpa perpanjangan |

Transisi yang diizinkan:

- `trial` → `active`, `past_due`, `suspended`, `cancelled`, `expired`
- `active` → `past_due`, `suspended`, `cancelled`, `expired`
- `past_due` → `active`, `suspended`, `cancelled`, `expired`
- `suspended` → `active`, `cancelled`, `expired`
- `cancelled` → `expired`
- `expired` → `active`

Semua transisi divalidasi di `SubscriptionService::changeStatus()` dan dicatat pada `subscription_events` + `activity_logs`.

## 4. Siklus otomatis

Command `memberku:process-subscriptions` dijadwalkan harian pukul 00:30:

1. `trial` dengan `trial_ends_at` lewat → `expired`.
2. `active`/`past_due` dengan `current_period_end` lewat:
   - jika `cancel_at_period_end` → `cancelled`;
   - jika masih `active` → `past_due` dan `grace_ends_at = now + PLATFORM_PAST_DUE_GRACE_DAYS`.
3. `past_due` dengan `grace_ends_at` lewat → `suspended`.

Perpanjangan manual (`SubscriptionService::renew`) memulai periode baru dan mengaktifkan kembali langganan. Perubahan status mengirim notifikasi `subscription_status_changed` ke owner aktif.

## 5. Kuota dan enforcement

`SubscriptionUsageService`:

| Metrik | Sumber hitung | Enforced di |
|---|---|---|
| Staff | `business_users` aktif + invited, selain owner | `BusinessInvitationService::invite`, `BusinessUserService::reactivate` |
| Member | `memberships` selain `cancelled` | `MembershipService::join` |
| Program | `loyalty_programs` selain `ended` | `LoyaltyProgramService::create` |
| Transaksi | Counter periode berjalan | `TransactionService::performCompletion` |

Aturan:

- Kuota dicek di dalam DB transaction dengan `lockForUpdate` pada baris langganan agar dua request tidak sama-sama lolos pada sisa kuota terakhir.
- Kuota transaksi hanya dikonsumsi pada transisi nyata `draft` → `completed`; rollback transaksi domain juga membatalkan konsumsi.
- Pelanggaran kuota melempar `ValidationException` dengan pesan berbahasa Indonesia dan saran upgrade paket.
- Penurunan paket tidak menghapus data. Tenant yang sudah melewati kuota baru akan terblokir saat menambah data berikutnya.

## 6. Entitlement middleware

- `subscription.active` (`EnsureBusinessSubscription`) memblokir halaman operasional tenant dengan HTTP 403 saat status `suspended`, `cancelled`, atau `expired`.
- Halaman `business.billing` selalu dapat diakses agar owner melihat status, kuota, dan riwayat.
- `plan.feature:<feature>` (`EnsurePlanFeature`) memblokir route fitur yang tidak ada pada paket.
- Route yang digating: import member, program loyalitas, reward/penukaran, laporan, unduhan export, dan audit log.

Paket default harus memuat semua fitur agar tenant existing tetap berfungsi setelah upgrade Phase 10.

## 7. Halaman platform

| Route | Fungsi |
|---|---|
| `/platform/plans` | CRUD paket, kuota, fitur, paket default |
| `/platform/subscriptions` | Daftar dan filter langganan tenant |
| `/platform/subscriptions/{subscription}` | Ubah paket/status, perpanjang, jadwalkan pembatalan, referensi billing, timeline |
| `/platform/usage` | Pemakaian kuota seluruh tenant + filter risiko |
| `/platform/operations` | Heartbeat scheduler/queue, job gagal, jadwal command, retensi |

Tenant owner/manager dengan permission `billing.view` dapat membuka `/app/{business}/billing` untuk melihat paket, pemakaian, status, dan riwayat langganan.

## 8. Monitoring

- `memberku:heartbeat` berjalan tiap menit dan menulis `platform_heartbeats` (`scheduler`).
- `RecordQueueHeartbeat` adalah job queue yang berjalan tiap menit dan menulis heartbeat `queue`.
- Halaman operasional menandai heartbeat sebagai `healthy`, `stale`, atau `missing` berdasarkan `PLATFORM_SCHEDULER_STALE_MINUTES` dan `PLATFORM_QUEUE_STALE_MINUTES`.
- Job gagal terakhir ditampilkan dari tabel `failed_jobs` (maksimal 10).

## 9. Workflow penangguhan tenant

Penangguhan langganan **berbeda** dari status usaha (`businesses.status`):

1. Biarkan `memberku:process-subscriptions` menandai `past_due`, atau ubah status secara manual dari halaman langganan.
2. Setelah masa tenggang, tenant menjadi `suspended`; halaman operasional mengembalikan 403 dan banner muncul di layout.
3. Owner tetap dapat membuka halaman billing untuk melihat status.
4. Setelah pembayaran manual dikonfirmasi, Super Admin menekan **Perpanjang periode** atau mengubah status ke `active`.
5. Aksi sensitif tercatat pada `activity_logs` dan `subscription_events`.

## 10. Konfigurasi

| Variabel | Default | Fungsi |
|---|---|---|
| `PLATFORM_DEFAULT_PLAN` | `starter` | Kode paket default untuk tenant baru |
| `PLATFORM_PAST_DUE_GRACE_DAYS` | `7` | Lama masa tenggang `past_due` |
| `PLATFORM_SCHEDULER_STALE_MINUTES` | `5` | Ambang heartbeat scheduler |
| `PLATFORM_QUEUE_STALE_MINUTES` | `10` | Ambang heartbeat queue |
| `PLATFORM_BACKUP_RETENTION_DAYS` | `14` | Retensi backup |
| `PLATFORM_DATA_RETENTION_DAYS` | `365` | Retensi data tenant non-aktif |

## 11. Batasan saat ini

- Belum ada provider pembayaran, invoice otomatis, atau webhook billing. Kolom `billing_provider`, `external_customer_id`, dan `external_subscription_id` hanya untuk referensi manual.
- Tidak ada perhitungan pajak, prorasi, atau multi-currency conversion.
- Email transaksional memakai pipeline notifikasi existing; template email khusus platform belum dipisahkan.
- Backup/restore mengandalkan prosedur operasional pada `docs/BACKUP_RESTORE.md`, bukan fitur in-app.
