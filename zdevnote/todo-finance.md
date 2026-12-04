# TODO Finance: Keuangan Menyeluruh

Halaman terkait: `/adminstb/finance/dashboard` ([Dashboard.vue](resources/js/pages/finance/Dashboard.vue)), `/adminstb/finance/operasional` ([Operasional.vue](resources/js/pages/finance/Operasional.vue)), Aturan Komisi, Riwayat Komisi, Rekap & Setoran, Laporan.

Tujuan: satu tempat untuk menjawab **berapa omset, berapa yang benar-benar masuk, berapa untung bersih, berapa uang yang masih di pelanggan, berapa yang masih dipegang collector, berapa yang harus dibayar ke sales/teknisi**, dan **berapa modal per pelanggan baru serta berapa bulan balik modalnya**.

## Pembagian model AI

| Model | Dipakai untuk |
| --- | --- |
| **Haiku 5.5** | Perubahan kecil dan mekanis: label, teks, kolom tambahan di tabel, keterangan di layar. |
| **Sonnet 5.5** | Halaman/komponen UI, grafik, ekspor, form pengaturan. |
| **Opus 5.5** | Logika uang: rumus laba, piutang, komisi, modal per pelanggan, skema database baru, dan semua yang harus cocok antara billing dan finance. |

Aturan umum tiap fase: tulis atau perbarui test Pest (angka uang **wajib** ada test dengan contoh hitungan), jalankan `php artisan test --compact` untuk file terkait, lalu `vendor/bin/pint --dirty --format agent`. Semua nominal disimpan dan dihitung dalam Rupiah bulat.

---

## Kondisi sekarang (hasil cek kode, 26 Nov 2026)

- **Pemasukan** = tabel `payments` (tunai, transfer, Midtrans). Pembayaran sebagian dimungkinkan; invoice baru `paid` kalau total pembayaran ≥ nominal.
- **Pengeluaran** = hanya catatan manual di Operasional (`expenses`, 7 kategori).
- **Komisi** (`commissions`): dibuat otomatis saat invoice lunas.
  - `monthly`: setiap invoice lunas → komisi sales pemilik client (aturan `self`) + komisi upline (aturan `referral`) kalau sales itu punya kepala tim.
  - `first_join`: hanya saat **invoice pertama** client lunas, dengan pola self + referral yang sama.
  - Nominal disalin ke baris komisi saat dibuat, jadi perubahan aturan tidak mengubah komisi lama. Status `pending` → `paid` lewat tombol "Tandai dibayar".
- **Upah teknisi** = `work_orders.total_cost` (PSB Rp100.000, tarik kabel Rp400.000/km, maintenance dari Daftar Kerusakan). **Belum** masuk ke dashboard finance.
- **Piutang** di dashboard = jumlah nominal invoice yang belum `paid`. **Bug**: pembayaran sebagian tidak dikurangkan.
- **Biaya Midtrans** (potongan QRIS/VA) tidak tercatat di mana pun.
- **Material** (ONT/modem, kabel drop, konektor, adaptor) per pemasangan **tidak tercatat**, padahal ini komponen modal pelanggan baru terbesar setelah upah.

---

## Fase 0: Keputusan owner

Tidak ada kode. Jawaban owner (26 Nov 2026) menentukan rumus di fase berikutnya.

- [x] **Omset dihitung dari mana?** Tampilkan **keduanya**: **Omset** = total tagihan terbit, **Penerimaan** = uang yang benar-benar masuk.
- [x] **Komisi & gaji dicatat otomatis sebagai utang** ke sales/karyawan. Saldonya disimpan; saat diambil (dicairkan), saldo utang dikurangi dan kas keluar.
  - Kategori "Gaji & Upah" di Operasional tidak dipakai untuk komisi supaya tidak terhitung dua kali.
- [x] **Upah teknisi dibebankan saat dibayar** (bukan saat WO selesai), tapi tampilkan **indikator "upah teknisi belum dibayar: Rp…"** dari WO selesai yang belum dibayar.
- [x] **Payment gateway**: biayanya mengikuti halaman pembayaran; tidak perlu tarif perkiraan di config. Metode bayar tetap tiga: **tunai / transfer / PG (Midtrans)** (sudah ada di `payments.method`).
  - [ ] *Perlu dipastikan*: biaya PG **ditanggung pelanggan** (ditambahkan ke total di halaman bayar) atau **dipotong dari uang yang kita terima**? Kalau dipotong, nominal potongannya dicatat per pembayaran dari data Midtrans.
- [x] **Material per pemasangan** = **kabel drop + patchcore (sambungan)** saja. Panjang kabel sudah ada di sistem (`work_orders.planned_cable_m` dan perhitungan topologi). Yang belum ada: **harga kabel per meter** dan **harga patchcore**.
- [x] **Modem dipinjamkan** → dicatat sebagai **aset**, bukan modal habis. Kalau rusak, kita ganti (biaya ganti masuk maintenance). **Modem dan adaptor dicatat terpisah.**
- [x] **Komisi tidak ditarik kembali (tanpa clawback).** Komisi dicatat, tapi **baru cair setelah pelanggan membayar tagihan pertama**; pelanggan yang belum bayar tidak menghasilkan komisi. (Sudah sesuai dengan kode sekarang: komisi dibuat saat invoice lunas.)
- [x] **Harga paket berubah**: tagihan pelanggan lama ikut berubah atau tetap harga lama? (belum dijawab)
- [x] **Biaya tetap jaringan** ada dua jenis belanja:
  - **Bandwidth glondongan**: beli paket (contoh 100 Mbps untuk sekian user), dibagi ke pelanggan aktif.
  - **Biaya per IP**: tarif Rp per IP.

## Fase 1: Perbaikan angka yang salah sekarang (Opus 5.5)

Tidak bergantung pada fase lain. Angka di dashboard langsung jadi benar.

- [ ] Piutang = **sisa** tagihan (`amount − SUM(payments)`) untuk invoice yang belum lunas, bukan nominal penuh. Termasuk invoice status `pending`/`failed` dari Midtrans.
- [ ] Tampilkan **Kas di collector** (tunai sudah diterima tapi belum disetor) di Dashboard Finance, ambil dari data Rekap & Setoran yang sudah ada.
- [ ] Test: invoice Rp150.000 dibayar tunai Rp50.000 → piutang Rp100.000, bukan Rp150.000.

## Fase 2: Sinkronisasi billing ↔ finance (Opus 5.5)

Satu sumber angka. Semua biaya yang sudah tercatat di modul lain ikut masuk otomatis.

- [ ] Buat `FinanceSummaryService` sebagai satu-satunya tempat rumus keuangan (dipakai dashboard, laporan, dan ekspor), dengan input periode (bulan/tahun) dan filter opsional (sales, wilayah).
- [ ] Biaya otomatis per periode, tiap sumber tampil sebagai baris terpisah:
  - [ ] Komisi sales: `monthly` + `first_join`, dipisah self vs referral (kepala tim). Tercatat sebagai **utang komisi** saat terjadi; kas berkurang saat dicairkan.
  - [ ] Upah teknisi: `work_orders.total_cost`, dibebankan **saat dibayar**, dipisah PSB / jaringan / maintenance. Perlu status bayar per WO (belum ada).
  - [ ] Biaya payment gateway: dicatat per pembayaran `midtrans` (menunggu kepastian siapa yang menanggung, lihat Fase 0).
  - [ ] Pengeluaran manual Operasional (sudah ada).
- [ ] Tandai di form Operasional: "Komisi & upah WO sudah otomatis, jangan dicatat di sini" untuk mencegah dobel.
- [ ] **Saldo utang komisi/gaji** per sales/karyawan dan **upah teknisi belum dibayar** tampil di dashboard.
- [ ] Test rekonsiliasi: total di dashboard = jumlah dari tiap tabel sumber untuk data contoh yang sama.

## Fase 3: Komisi sales & sub-sales (Opus 5.5 untuk logika, Sonnet 5.5 untuk UI)

Struktur sekarang: setiap sales punya aturan `self` (komisi dari client sendiri) dan, kalau dia kepala tim, aturan `referral` (komisi dari client anggota timnya). Masing-masing punya nominal `first_join` dan `monthly`.

- [ ] Halaman **Aturan Komisi** dibuat jelas per tim:
  - pohon kepala tim → anggota, dengan aturan self & referral di tiap baris;
  - simulasi: "1 client baru paket Rp150.000 → sales dapat X, kepala tim dapat Y, sisa untuk perusahaan Z".
- [ ] **Template aturan default** untuk sales baru (supaya tidak ada sales tanpa aturan = komisi 0 tanpa disadari). Peringatan di daftar sales yang belum punya aturan.
- [ ] Opsi komisi **persen dari harga paket** selain nominal tetap (keputusan Fase 0), tetap disalin ke baris komisi saat terjadi.
- [ ] **Riwayat perubahan aturan** (siapa, kapan, dari berapa ke berapa).
- [ ] **Pembayaran komisi per periode**: pilih sales + bulan → total komisi pending → "Bayar" sekaligus (bukan satu-satu), dengan slip/rekap yang bisa dikirim ke sales via WhatsApp.
- [ ] Pastikan komisi `first_join` tetap **hanya muncul setelah invoice pertama lunas** (tanpa clawback, keputusan Fase 0), dan ada test untuk pelanggan yang berhenti sebelum bayar.
- [ ] Rekap per sales & per tim: client aktif, omset dari client-nya, komisi terhitung, sudah dibayar, belum dibayar.
- [ ] Test: sub-sales tutup 1 client → komisi self ke sub-sales + referral ke kepala tim; sales tanpa kepala tim → hanya self.

## Fase 4: Dashboard keuangan lengkap (Sonnet 5.5, rumus dari Fase 2)

Satu layar ringkas per bulan, dengan perbandingan bulan lalu dan tahun lalu.

- [ ] **Omset** (tagihan terbit) dan **Penerimaan** (uang masuk), dengan rincian tunai / transfer / online.
- [ ] **Laba bersih** = Penerimaan − (komisi terhutang + upah teknisi yang dibayar + biaya gateway + biaya jaringan + operasional).
- [ ] **Piutang** total + **umur piutang**: belum jatuh tempo, 1–30 hari, 31–60 hari, > 60 hari (kandidat isolir).
- [ ] **Kas di collector**, **saldo utang komisi/gaji**, dan **upah teknisi belum dibayar**.
- [ ] **Tingkat tertagih** (*collection rate*) bulan ini = tagihan lunas ÷ tagihan terbit.
- [ ] **MRR** (pendapatan bulanan berulang dari pelanggan aktif), **ARPU** (rata-rata per pelanggan), jumlah pelanggan baru, berhenti, dan **churn %**.
- [ ] Rincian per sales, per paket, dan per wilayah (desa/kecamatan dari data client).
- [ ] Setiap angka bisa diklik untuk melihat daftar baris penyusunnya (drill-down), supaya bisa dicek manual.

## Fase 5: Modal per pelanggan baru & balik modal (Opus 5.5)

Butuh Fase 2 (biaya otomatis) dan keputusan material di Fase 0.

- [ ] Pengaturan harga material: **kabel drop per meter** dan **patchcore per buah**. Panjang kabel diambil dari `work_orders.planned_cable_m` / topologi yang sudah ada.
- [ ] **Aset pinjaman**: modem dan adaptor dicatat terpisah per pelanggan (harga beli, tanggal pasang, status dipinjam/rusak/kembali). Penggantian karena rusak masuk biaya maintenance.
- [ ] **Biaya tetap jaringan**: input belanja **bandwidth glondongan** (harga paket, kapasitas Mbps, kapasitas user) dan **biaya per IP** (tarif × jumlah IP) per bulan.
- [ ] **Modal pasang per pelanggan** = upah PSB + kabel (meter × harga) + patchcore + komisi first join (self + referral). Modem + adaptor ditampilkan terpisah sebagai aset.
- [ ] **Rata-rata modal pelanggan baru** per bulan / per paket / per sales.
- [ ] **Untung bulanan per pelanggan** = harga paket − komisi monthly (self + referral) − biaya gateway (kalau ditanggung kita) − porsi biaya tetap ((bandwidth + biaya IP + operasional) ÷ jumlah pelanggan aktif).
- [ ] **Balik modal (bulan)** = modal pasang ÷ untung bulanan per pelanggan, per paket. Tandai paket yang balik modalnya lebih lama dari batas yang diatur owner, atau yang untung bulanannya ≤ 0.
- [ ] Untuk pelanggan nyata: bulan ke berapa dia sudah balik modal (akumulasi untung ≥ modal pasangnya).
- [ ] Test dengan contoh hitungan di bawah.

**Contoh hitungan (angka ilustrasi, bukan data asli):**

| Komponen | Nilai |
| --- | ---: |
| Upah PSB teknisi | Rp100.000 |
| Kabel drop 80 m × Rp1.500 | Rp120.000 |
| Patchcore | Rp15.000 |
| Komisi first join (sales + kepala tim) | Rp75.000 |
| **Modal pasang** | **Rp310.000** |
| Aset dipinjamkan (modem + adaptor, dicatat terpisah) | Rp250.000 |
| Harga paket per bulan | Rp150.000 |
| Komisi monthly (sales + kepala tim) | − Rp15.000 |
| Biaya gateway (kalau ditanggung kita) | − Rp1.000 |
| Porsi bandwidth + biaya IP + operasional per pelanggan | − Rp40.000 |
| **Untung bulanan per pelanggan** | **Rp94.000** |
| **Balik modal pasang** | **310.000 ÷ 94.000 ≈ 3,3 bulan** |
| **Balik modal termasuk aset** | **560.000 ÷ 94.000 ≈ 6,0 bulan** |

## Fase 6: Laporan & ekspor (Sonnet 5.5)

- [ ] Laporan **laba rugi bulanan** (format sederhana, bisa dicetak).
- [ ] Daftar **piutang per pelanggan** (nama, desa, collector, sisa, umur), bisa difilter per collector untuk dibawa menagih.
- [ ] Rekap **komisi per sales** per bulan.
- [ ] Ekspor **Excel (CSV)** dan **PDF** untuk semua laporan di atas.

## Fase 7: Ketertiban data keuangan (Opus 5.5)

- [ ] **Tutup buku bulanan**: bulan yang sudah ditutup tidak bisa diubah (pembayaran, pengeluaran, komisi) kecuali dibuka lagi oleh owner, dengan catatan.
- [ ] **Jejak audit** untuk perubahan dan penghapusan data uang (siapa, kapan, nilai lama → baru).
- [ ] Penanganan **bayar dobel / refund** (misalnya pelanggan membayar dua link Midtrans): dicatat sebagai kelebihan bayar yang bisa dikembalikan atau dipotong ke bulan berikutnya.
- [ ] **Rekonsiliasi Midtrans**: cocokkan total pembayaran online di aplikasi dengan laporan settlement Midtrans per bulan.

---

## Urutan pengerjaan yang disarankan

1. Fase 0 sudah dijawab kecuali soal perubahan harga paket dan siapa yang menanggung biaya PG. Fase 1 (bug piutang) bisa langsung dikerjakan.
2. Fase 2 sebelum Fase 4 dan Fase 5: semua angka di dashboard harus berasal dari satu service.
3. Fase 3 bisa paralel dengan Fase 4.
4. Fase 5 setelah material per WO tersedia.
5. Fase 6 dan Fase 7 terakhir.
