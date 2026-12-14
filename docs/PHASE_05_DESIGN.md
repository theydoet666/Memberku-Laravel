# Desain Phase 05 — Loyalty Program & Stamp Rules

Status: disetujui 14 Desember 2026.

Phase ini hanya mengatur **konfigurasi program** dan **rule engine murni**. Wallet, ledger, earn
saat transaksi, expiry job, dan manual adjustment tetap menjadi scope Phase 06. Evaluator dibuat
sebagai service murni supaya Phase 06 tinggal memanggil tanpa menulis ulang logika.

## 1. Skema data

### `loyalty_programs`
- `id`
- `business_id` → `businesses.id` (restrict; data loyalty tidak dihapus fisik)
- `name` varchar 160
- `description` text nullable
- `status` enum: `draft`, `active`, `paused`, `ended`
- `starts_at`, `ends_at` nullable timestamp (UTC)
- `timezone` varchar 64 (default timezone usaha)
- `accumulation_mode` enum: `reset_on_reward`, `deduct_cost`
- `expiry_mode` enum: `never`, `days_after_earned`, `fixed_date`
- `expiry_days` unsigned int nullable
- `expiry_at` timestamp nullable
- `stacking_mode` enum: `highest_only`, `sum`, `priority`
- `priority` smallint default 100
- `minimum_transaction_amount` decimal(14,2) nullable
- `max_stamps_per_transaction` unsigned int nullable
- `current_version` unsigned int default 1
- `created_by` → `users.id` nullable
- timestamps
- Index `(business_id, status)`, index `(business_id, starts_at, ends_at)`

### `loyalty_stamp_rules`
- `id`
- `business_id` → `businesses.id`
- `loyalty_program_id` → `loyalty_programs.id`
- `name` varchar 160
- `rule_type` enum: `per_transaction`, `amount_threshold`, `item_based`
- `priority` smallint default 100
- `is_active` boolean default true
- `minimum_amount` decimal(14,2) nullable
- `amount_step` decimal(14,2) nullable
- `stamps_per_step` unsigned int nullable
- `stamps_per_transaction` unsigned int nullable
- `max_stamps_per_transaction` unsigned int nullable
- `rounding` enum: `floor`, `round`, `ceil` default `floor`
- `item_rule_json` JSON nullable
- `valid_from`, `valid_until` timestamp nullable
- `version` unsigned int default 1
- timestamps
- Index `(business_id, loyalty_program_id, is_active, priority)`

`item_rule_json`:
```json
{
  "items": [
    { "code": "KOPI-SUSU", "name": "Kopi Susu", "stamps": 1, "basis": "line" },
    { "code": "BEANS-250", "name": "Biji Kopi 250g", "stamps": 2, "basis": "quantity" }
  ]
}
```
`basis`: `line` = stamp per baris item yang cocok, `quantity` = stamp × kuantitas.

### `loyalty_program_versions`
- `id`, `business_id`, `loyalty_program_id`, `version_number` unsigned int
- `snapshot` JSON (program + seluruh rule saat snapshot)
- `created_by` nullable, `created_at` saja (immutable)
- Unique `(loyalty_program_id, version_number)`

Versi dibuat saat program diaktifkan dan setiap konfigurasi diubah ketika status bukan `draft`.
Transaksi Phase 06 menyalin snapshot versi ini, sehingga perubahan rule tidak mengubah histori.

## 2. Enum

- `ProgramStatus`: `draft`, `active`, `paused`, `ended`. Transisi:
  `draft → active`, `active → paused`, `active → ended`, `paused → active`, `paused → ended`.
  `ended` terminal. Label bahasa Indonesia.
- `AccumulationMode`: `reset_on_reward`, `deduct_cost`.
- `ExpiryMode`: `never`, `days_after_earned`, `fixed_date`.
- `StackingMode`: `highest_only`, `sum`, `priority`.
- `RuleType`: `per_transaction`, `amount_threshold`, `item_based`.
- `RoundingMode`: `floor`, `round`, `ceil`.

Manual adjustment **bukan** rule type. Ia operasi ledger Phase 06 yang wajib memakai izin
`loyalty.manage` dan alasan (lihat `docs/LOYALTY.md`).

## 3. Rule engine

DTO readonly:
- `StampContext` — `amount` (string decimal), `items` (`StampItem[]`), `occurredAt` (CarbonImmutable).
- `StampItem` — `code`, `name`, `quantity`, `lineTotal`.
- `StampEvaluation` — `stamps`, `capApplied`, `breakdown` (`StampsRuleResult[]`), `snapshot`.

`App\Domain\Loyalty\StampRuleEvaluator::evaluate(LoyaltyProgram $program, iterable $rules, StampContext $context): StampEvaluation`

Algoritma:
1. Tolak evaluasi jika program tidak `active` atau `occurred_at` di luar `starts_at`/`ends_at`.
2. Filter rule: `is_active`, `valid_from <= occurred_at`, `valid_until >= occurred_at`.
3. Hitung stamp setiap rule:
   - `per_transaction`: `stamps_per_transaction` jika `amount >= minimum_amount` (default 0).
   - `amount_threshold`: langkah = `amount / amount_step` dengan rounding; stamp = `langkah × stamps_per_step`,
     hanya jika `amount >= minimum_amount` (default 0).
   - `item_based`: jumlahkan stamp item yang cocok; `basis=line` menambah `stamps` per baris,
     `basis=quantity` menambah `stamps × quantity`; `quantity` minimal 1.
4. Terapkan `max_stamps_per_transaction` per rule.
5. Kombinasikan sesuai `stacking_mode`:
   - `highest_only`: ambil nilai rule tertinggi.
   - `sum`: jumlahkan semua rule.
   - `priority`: ambil rule dengan `priority` terkecil (angka kecil = prioritas tinggi).
6. Terapkan cap `max_stamps_per_transaction` program.
7. Kembalikan breakdown + snapshot program/rule yang dipakai.

Evaluator tidak pernah memakai jumlah stamp dari client dan tidak menulis ke database.

## 4. Service

`App\Domain\Loyalty\LoyaltyProgramService` (DB transaction + `lockForUpdate`):
- `create(Business, array $data, User $actor): LoyaltyProgram` — validasi config, simpan versi 1, audit.
- `update(Business, LoyaltyProgram, array $data, User $actor): LoyaltyProgram` — tolak jika `ended`;
  buat versi baru bila status bukan `draft`.
- `changeStatus(Business, LoyaltyProgram, ProgramStatus, User $actor): LoyaltyProgram` — transisi valid,
  aktivasi memvalidasi config + konflik, hentikan program menutup versi.
- `delete(Business, LoyaltyProgram, User $actor): void` — hanya `draft` dan belum punya versi > 1.
- `addRule`, `updateRule`, `deleteRule` — aturan hanya boleh diubah saat `draft`/`paused`; perubahan
  pada `paused` membuat versi baru.
- `rulesInEvaluationOrder(LoyaltyProgram)` — rule aktif terurut priority.

### Validasi config
- `expiry_mode=days_after_earned` wajib `expiry_days ≥ 1`; `fixed_date` wajib `expiry_at` di masa depan;
  `never` mengabaikan keduanya.
- `starts_at < ends_at` bila keduanya diisi.
- Saat aktivasi: minimal satu rule aktif, program punya periode yang belum berakhir, dan rule valid.
- `amount_threshold`: `amount_step > 0`, `stamps_per_step ≥ 1`.
- `per_transaction`: `stamps_per_transaction ≥ 1`.
- `item_based`: `item_rule_json.items` tidak kosong, tiap item punya `code`/`name` dan stamp ≥ 1.

### Validasi konflik antar-program
Program `active` yang periodenya tumpang tindih harus:
- memakai `stacking_mode` yang sama, dan
- memiliki `priority` unik.

Jika tidak terpenuhi, aktivasi ditolak dengan pesan yang menyebut program bentrok. Tujuannya mencegah
stamp ganda yang ambigu.

## 5. Route dan UI

| Route | Akses |
|---|---|
| `GET /app/{business}/loyalty` | `loyalty.view` |
| `GET /app/{business}/loyalty/{program}` | `loyalty.view`; aksi tulis butuh `loyalty.manage` |

- `loyalty.index`: daftar program (status, periode, mode, versi), form buat program, empty state.
- `loyalty.show`: editor program, daftar rule (tambah/ubah/hapus), tombol aktifkan/pause/end dengan
  konfirmasi, riwayat versi, panel **preview kartu stamp** + simulasi nominal/item.
- Semua komponen memakai `business.context`, `LoyaltyProgramPolicy`, dan `BusinessContext::can`.
- Sidebar menambah menu "Program loyalitas" jika user punya `loyalty.view`.

## 6. Keamanan dan audit

- Route staff memakai `business.context`; program tenant lain → 404, aksi lintas tenant → 403.
- Customer tidak punya akses halaman editor.
- Audit: `loyalty.program_created`, `loyalty.program_updated`, `loyalty.program_status_changed`,
  `loyalty.rule_created`, `loyalty.rule_updated`, `loyalty.rule_deleted`, `loyalty.version_created`.
- Tidak ada stamp yang dihitung dari input client; preview hanya memakai evaluator server.

## 7. Test

Unit (`StampRuleEvaluatorTest`):
- tiap rule type, minimum amount, kelipatan + `floor`/`round`/`ceil`, cap per rule dan cap program,
- `highest_only`, `sum`, `priority`, rule tidak aktif / di luar masa berlaku,
- program non-active dan periode program.

Feature (`LoyaltyProgramServiceTest`):
- CRUD, validasi config, transisi status, versioning, konflik program, delete draft, tenant isolation.

Feature HTTP (`LoyaltyHttpTest`):
- otorisasi owner/manager/staff, customer tanpa akses, IDOR program tenant lain, validasi form,
  aktivasi via UI, preview tidak menyimpan data.

## 8. Dokumentasi

- `docs/LOYALTY.md` — konsep, status, rule type, stacking, expiry, manual adjustment, contoh
  konfigurasi coffee shop, barbershop, laundry, dan restoran.
- Update `docs/DATABASE.md`, `docs/ERD.md`, `docs/ROLE_PERMISSION_MATRIX.md`,
  `docs/TECHNICAL_DECISIONS.md` (keputusan akhir lot expiry Phase 06), `README.md`,
  `docs/PHASE_CHECKLIST.md`.

## 9. Keputusan terbuka yang diselesaikan

`TECHNICAL_DECISIONS.md` mencatat bahwa expiry per lot belum punya tabel konsumsi. Keputusan final:
Phase 06 menambah `stamp_lot_consumptions` (wallet_id, earn_ledger_id, consumption_ledger_id,
consumed_stamps, consumed_at) sehingga `deduct_cost` mengurangi lot tertua yang belum kedaluwarsa.
Phase 05 tidak membuat tabel tersebut karena belum ada ledger.
