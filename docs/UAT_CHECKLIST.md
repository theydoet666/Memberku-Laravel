# UAT Checklist — MEMBERKU (Phase 11)

Checklist User Acceptance Testing untuk 4 skenario bisnis utama sebelum rilis produksi.

## 1. Skenario Coffee Shop (`reset_on_reward`, `per_transaction`)
- [ ] Owner mendaftarkan usaha, mengunggah logo, dan Super Admin mengaktifkan usaha.
- [ ] Owner membuat program loyalitas `Beli 10 Kopi Gratis 1` (`per_transaction`, `reset_on_reward`).
- [ ] Customer bergabung via link/QR usaha, menerima nomor member unik & kartu digital.
- [ ] Staff mencatat transaksi selesai -> saldo wallet bertambah 1 stamp, customer menerima notifikasi.
- [ ] Setelah mencapai 10 stamp, customer request QR redemption -> staff scan & konfirmasi -> saldo di-reset dan status redemption `fulfilled`.

## 2. Skenario Salon / Barbershop (`deduct_cost`, `item_based`)
- [ ] Owner membuat program dengan aturan `item_based` (mis. Potong Rambut = 1 stamp, Hair Spa = 2 stamp) dan mode `deduct_cost`.
- [ ] Staff mencatat transaksi dengan 2 item layanan -> evaluator menghitung total stamp di server.
- [ ] Customer menukar reward 5 stamp dengan bantuan staff -> saldo berkurang 5 (sisa tetap tersimpan).
- [ ] Manager melakukan void transaksi yang belum dipakai stamp-nya -> stamp dibalik via ledger `reversal`.

## 3. Skenario Laundry (`amount_threshold`, `expiry_days`)
- [ ] Owner mengonfigurasi aturan `amount_threshold` (kelipatan Rp 25.000 = 1 stamp, `floor`, min transaksi Rp 25.000) dengan masa berlaku stamp 90 hari.
- [ ] Transaksi di bawah Rp 25.000 tidak menghasilkan stamp; transaksi Rp 60.000 menghasilkan 2 stamp.
- [ ] Command `memberku:expire-stamps` memproses lot kedaluwarsa secara idempoten dan mengirim notifikasi.

## 4. Skenario Restoran (Multi-Staff, Export, Audit & Subscription)
- [ ] Owner mengundang Manager dan Kasir (`staff`). Kasir dapat membuat transaksi & konfirmasi QR, tetapi ditolak (403) saat mencoba void, akses laporan, atau audit log.
- [ ] Manager melihat ringkasan omzet, laporan stok reward, rekonsiliasi wallet–ledger (0 selisih), dan mengunduh queued CSV export (email/HP customer dimasking).
- [ ] Owner menguji import CSV member (dry-run preview lalu eksekusi idempoten).
- [ ] Super Admin memeriksa `/platform/audit`, `/platform/usage`, dan `/platform/operations`.

## Persetujuan UAT
- **Status:** Siap untuk sign-off operator/stakeholder pada lingkungan staging sebelum go-live produksi.
