# Customer UX — QA Checklist Manual

Checklist manual untuk smoke test responsive & aksesibilitas pengalaman konsumen (Phase 08). Jalankan pada
Chrome/Edge (desktop + mode mobile device) dan satu ponsel nyata bila tersedia.

## 1. Dashboard lintas usaha

- [ ] Login sebagai customer yang menjadi member di ≥ 2 usaha.
- [ ] `/dashboard` menampilkan **semua** membership dengan **nama usaha** jelas di tiap kartu.
- [ ] Saldo stamp tampil **per usaha** (bukan total global).
- [ ] Tidak ada kebocoran data usaha lain (hanya membership milik akun tersebut).

## 2. Kartu member digital

- [ ] Kartu menampilkan nama usaha, nomor member, status, dan identitas QR.
- [ ] Pada layar sempit (≤ 375px), kartu tetap terbaca tanpa scroll horizontal.
- [ ] QR terlihat jelas dan dapat dipindai.

## 3. Stamp progress & kedaluwarsa

- [ ] `membership.history` menampilkan saldo per program + tanggal kedaluwarsa stamp terdekat (bila ada).
- [ ] `membership.rewards` menampilkan progress bar saldo menuju biaya tiap reward.
- [ ] Progress bar menampilkan nilai `aria-valuenow` yang benar dan label terbaca screen reader.

## 4. Reward & penukaran

- [ ] Katalog reward menampilkan kelayakan (cukup stamp / kurang / stok habis) dengan indikasi jelas.
- [ ] Customer dapat meminta penukaran QR dan melihat token sekali pakai.
- [ ] Setelah staff mengonfirmasi, customer menerima notifikasi in-app + email.

## 5. Notifikasi

- [ ] Sidebar menampilkan badge jumlah belum dibaca (hilang bila 0).
- [ ] `/notifications` menampilkan daftar, filter unread/all, tandai baca per item, tandai semua baca.
- [ ] Nama usaha tampil pada notifikasi yang relevan.
- [ ] `/settings/notifications` dapat menonaktifkan email per kategori dan perubahan tersimpan (pesan sukses).

## 6. State kosong / error / loading

- [ ] Halaman notifikasi tanpa data menampilkan pesan kosong yang ramah (bukan error).
- [ ] Akses route yang tidak diizinkan (guest) di-redirect ke login.
- [ ] Error 403/404 menampilkan halaman custom tanpa detail internal.

## 7. Aksesibilitas

- [ ] Semua kontrol interaktif memiliki `aria-label` atau teks yang terbaca.
- [ ] Navigasi keyboard: fokus terlihat, urutan tab masuk akal, tombol dapat dioperasikan dengan Enter/Space.
- [ ] Kontras teks cukup pada mode terang dan gelap.
- [ ] Progress bar tidak menjadi satu-satunya indikator (ada teks angka).

## 8. PWA (manifest)

- [ ] `<link rel="manifest">` termuat di `<head>` (periksa DevTools → Application → Manifest).
- [ ] `theme-color` diterapkan pada browser mobile (address bar).
- [ ] Tidak ada error manifest (ikon dapat dimuat).

## 9. Responsive

- [ ] Tidak ada overflow horizontal pada lebar 360px, 768px, dan 1440px.
- [ ] Sidebar collapse di mobile dan dapat dibuka/ditutup.
- [ ] Target sentuh (tombol/checkbox) cukup besar di layar sentuh.

## Catatan

- Checklist ini melengkapi test otomatis; tidak menggantikan suite PHPUnit.
- Temuan ditindaklanjuti sebagai issue terpisah, bukan dianggap bagian dari scope Phase 08.
