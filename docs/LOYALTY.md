# Loyalty Program & Stamp Rules — MEMBERKU

Dokumen ini menjelaskan konfigurasi program loyalitas pada Phase 05. Perhitungan stamp disiapkan
sebagai service murni; wallet, ledger, transaksi, dan expiry job baru dijalankan pada Phase 06.

## 1. Batas Phase 05

Sudah tersedia:
- CRUD program loyalitas per usaha (draf, aktif, dijeda, berakhir).
- Aturan stamp: per transaksi, kelipatan nominal, dan produk/layanan tertentu.
- Pengaturan periode program, mode akumulasi, masa berlaku stamp, cap, prioritas, dan stacking.
- Versioning/snapshot konfigurasi.
- Pratinjau kartu stamp dan simulasi perhitungan di server.

Belum tersedia (Phase 06+):
- Wallet, ledger, earn saat transaksi, expiry job, reward, dan redemption.
- Manual adjustment. Operasi ini akan menjadi aksi ledger dengan izin `loyalty.manage` dan alasan
  wajib; bukan tipe aturan earn.

## 2. Siklus status program

| Status | Arti | Bisa memberi stamp? |
|---|---|---|
| `draft` | Baru dibuat, belum aktif | Tidak |
| `active` | Berjalan | Ya |
| `paused` | Dijeda sementara | Tidak |
| `ended` | Selesai permanen | Tidak |

Transisi yang diizinkan:

```text
draft  → active
active → paused, ended
paused → active, ended
ended  → (terminal)
```

Aturan tambahan:
- Aktivasi membutuhkan minimal satu aturan aktif.
- Aktivasi gagal bila periode program sudah berakhir.
- Program `ended` tidak dapat diubah atau dihapus; histonya dipertahankan.

## 3. Mode akumulasi

| Mode | Perilaku saat reward ditukar |
|---|---|
| `reset_on_reward` | Siklus stamp direset; wallet lama ditutup dan cycle baru dibuat (Phase 06) |
| `deduct_cost` | Stamp dikurangi sebesar biaya reward, sisa stamp tetap tersimpan |

Mode dipilih eksplisit per program. Satu program tidak menjalankan kedua perilaku sekaligus.

## 4. Masa berlaku stamp

| Mode | Field wajib | Perilaku |
|---|---|---|
| `never` | — | Stamp tidak kedaluwarsa |
| `days_after_earned` | `expiry_days` | Stamp kedaluwarsa N hari setelah diperoleh per lot |
| `fixed_date` | `expiry_at` | Seluruh stamp kedaluwarsa pada tanggal tertentu |

Zona waktu program default mengikuti zona waktu usaha. Waktu disimpan UTC dan ditampilkan sesuai
zona waktu program. Expiry per lot dieksekusi Phase 06.

## 5. Jenis aturan stamp

### 5.1 `per_transaction`
Memberi sejumlah stamp untuk setiap transaksi valid.

| Field | Keterangan |
|---|---|
| `stamps_per_transaction` | Jumlah stamp |
| `minimum_amount` | Nominal minimum agar aturan berlaku (opsional) |
| `max_stamps_per_transaction` | Cap stamp dari aturan ini (opsional) |

### 5.2 `amount_threshold`
Memberi stamp setiap kelipatan nominal.

| Field | Keterangan |
|---|---|
| `amount_step` | Nominal per langkah, harus > 0 |
| `stamps_per_step` | Stamp per langkah |
| `rounding` | `floor`, `round`, atau `ceil` untuk sisa pembagian |
| `minimum_amount` | Nominal minimum (opsional) |
| `max_stamps_per_transaction` | Cap stamp dari aturan ini (opsional) |

Contoh: `amount_step = 50000`, `stamps_per_step = 1`, `rounding = floor`.
Transaksi Rp99.999 menghasilkan 1 stamp; Rp100.000 menghasilkan 2 stamp.

### 5.3 `item_based`
Memberi stamp untuk produk/layanan tertentu. Disimpan di `item_rule_json`:

```json
{
  "items": [
    { "code": "KOPI-SUSU", "name": "Kopi Susu", "stamps": 1, "basis": "line" },
    { "code": "BEANS-250", "name": "Biji Kopi 250g", "stamps": 2, "basis": "quantity" }
  ]
}
```

- `basis = line`: satu kali stamp per baris item yang cocok.
- `basis = quantity`: stamp dikalikan kuantitas item (dibulatkan ke atas).
- Item dicocokkan berdasarkan `code` atau `name` (tanpa membedakan huruf besar/kecil).
- Item transaksi diisi pada Phase 06; Phase 05 hanya memvalidasi konfigurasi dan pratinjau.

### 5.4 Masa berlaku aturan
`valid_from` dan `valid_until` membatasi kapan aturan dipakai. Aturan di luar rentang tersebut
diabaikan meskipun program aktif.

## 6. Stacking dan prioritas

| Mode | Perilaku |
|---|---|
| `highest_only` | Hanya aturan dengan hasil stamp terbesar yang dipakai |
| `sum` | Semua aturan yang cocok dijumlahkan, lalu dibatasi cap program |
| `priority` | Hanya aturan dengan angka prioritas terkecil yang dipakai |

Angka prioritas kecil berarti lebih tinggi. Urutan evaluasi: prioritas, lalu ID.

Validasi:
- `priority` stacking: setiap aturan aktif wajib punya prioritas unik.
- Program aktif yang periodenya tumpang tindih wajib memakai `stacking_mode` yang sama dan
  `priority` program yang berbeda. Jika tidak, aktivasi ditolak.
- Cap program (`max_stamps_per_transaction`) diterapkan setelah semua aturan digabung.

## 7. Versioning dan snapshot

`loyalty_program_versions` menyimpan snapshot JSON immutable dari program + seluruh aturan.

- Versi 1 dibuat saat program dibuat.
- Versi baru dibuat saat program diaktifkan.
- Versi baru dibuat setiap perubahan konfigurasi/aturan ketika status bukan `draft`.
- Transaksi Phase 06 menyalin snapshot versi ini ke `transactions.rule_snapshot`/`stamp_ledgers.rule_snapshot`.

Dengan demikian perubahan aturan tidak mengubah perhitungan transaksi lampau.

## 8. Pratinjau

Halaman program menyediakan simulasi server-side: masukkan nominal (dan kode item opsional), lalu
sistem menampilkan jumlah stamp, breakdown aturan yang dipakai, serta kartu stamp. Pratinjau tidak
menulis transaksi, wallet, atau ledger.

## 9. Route dan permission

| Route | Permission |
|---|---|
| `GET /app/{business}/loyalty` | `loyalty.view` |
| `GET /app/{business}/loyalty/{program}` | `loyalty.view`; aksi tulis butuh `loyalty.manage` |

Owner dan manager dapat mengelola program. Staff hanya dapat melihat. Customer tidak memiliki akses.
Resource program tenant lain menghasilkan 404; aksi lintas tenant ditolak service dan policy.

Audit yang dicatat:
- `loyalty.program_created`
- `loyalty.program_updated`
- `loyalty.program_status_changed`
- `loyalty.program_deleted`
- `loyalty.rule_created`
- `loyalty.rule_updated`
- `loyalty.rule_deleted`

## 10. Contoh konfigurasi

### 10.1 Coffee shop
Tujuan: mendorong kunjungan rutin dan pembelian biji kopi.

| Pengaturan | Nilai |
|---|---|
| Mode akumulasi | `deduct_cost` |
| Stacking | `sum` |
| Cap program | 4 stamp/transaksi |
| Aturan 1 | `per_transaction`, 1 stamp, minimum Rp25.000 |
| Aturan 2 | `item_based`, biji kopi 250g = 2 stamp (`basis=quantity`) |
| Masa berlaku stamp | 90 hari setelah diperoleh |

Contoh: transaksi Rp120.000 dengan 2 bungkus biji kopi → 1 + 4 = 5, dibatasi cap menjadi 4 stamp.

### 10.2 Barbershop
Tujuan: reward loyalitas berbasis nominal dengan siklus pendek.

| Pengaturan | Nilai |
|---|---|
| Mode akumulasi | `reset_on_reward` |
| Stacking | `highest_only` |
| Aturan 1 | `per_transaction`, 1 stamp, minimum Rp50.000 |
| Aturan 2 | `amount_threshold`, Rp75.000 per stamp, `floor` |
| Masa berlaku stamp | Tidak kedaluwarsa |

Contoh: potong rambut Rp80.000 → aturan 1 = 1, aturan 2 = 1; `highest_only` memakai 1 stamp.
Ganti ke `sum` bila ingin 2 stamp.

### 10.3 Laundry
Tujuan: mendorong paket besar dengan aturan prioritas yang jelas.

| Pengaturan | Nilai |
|---|---|
| Mode akumulasi | `deduct_cost` |
| Stacking | `priority` |
| Aturan 1 (prioritas 10) | `item_based`, cuci express = 2 stamp (`basis=line`) |
| Aturan 2 (prioritas 50) | `amount_threshold`, Rp50.000 per stamp |
| Cap program | 6 stamp |
| Masa berlaku stamp | 60 hari |

Hanya aturan dengan prioritas 10 yang dipakai jika transaksi memuat cuci express.

### 10.4 Restoran
Tujuan: kombinasi nominal dan menu andalan.

| Pengaturan | Nilai |
|---|---|
| Mode akumulasi | `deduct_cost` |
| Stacking | `sum` |
| Aturan 1 | `amount_threshold`, Rp100.000 per stamp, `floor` |
| Aturan 2 | `item_based`, menu spesial = 1 stamp per baris |
| Cap program | 5 stamp |
| Masa berlaku stamp | 30 hari |

## 11. Implementasi

| Komponen | Lokasi |
|---|---|
| Enum | `app/Domain/Loyalty/Enums` |
| DTO | `app/Domain/Loyalty/Stamps` |
| Evaluator | `app/Domain/Loyalty/StampRuleEvaluator.php` |
| Snapshot | `app/Domain/Loyalty/LoyaltyProgramSnapshot.php` |
| Service | `app/Domain/Loyalty/LoyaltyProgramService.php` |
| Model | `app/Models/LoyaltyProgram.php`, `LoyaltyStampRule.php`, `LoyaltyProgramVersion.php` |
| Policy | `app/Policies/LoyaltyProgramPolicy.php` |
| UI | `resources/views/livewire/loyalty/index.blade.php`, `show.blade.php` |
| Test | `tests/Feature/Loyalty` |

## 12. Serah terima ke Phase 06

- Panggil `StampRuleEvaluator::evaluate($program, $program->rulesInEvaluationOrder(), new StampContext(...))`
  di dalam DB transaction saat transaksi `completed`.
- Simpan `StampEvaluation::$snapshot` ke transaksi/ledger.
- Jangan menerima `stamps` dari client.
- Manual adjustment wajib memakai izin `loyalty.manage` + alasan dan menulis ledger `adjustment`.
- Expiry per lot memakai `stamp_lot_consumptions` (lihat `TECHNICAL_DECISIONS.md`).
