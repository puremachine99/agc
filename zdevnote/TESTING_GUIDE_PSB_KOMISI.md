# Testing Guide — Pitching Sales sampai Komisi Bulan ke-2

Alur: **Sales input client → Admin buat WO PSB → Teknisi pasang & mapping ODP → Tagihan bulan 1 dibayar →
Tagihan bulan 2 dibayar → Komisi sales tercatat & dibayar admin.**

Aturan mesin: komisi baru muncul saat invoice **lunas penuh** (bayar sebagian = belum ada komisi).
Invoice pertama yang lunas memberi **First Join + Bulanan**; invoice berikutnya hanya **Bulanan**.
Kalau sales punya kepala (upline), kepala ikut dapat komisi **referral**.

**Persiapan**
- Login staf: `/adminstb/login`. Akun & password: `USER_TESTING.md`. Kalau diminta 2FA, aktifkan dulu.
- Akun yang dipakai: **Admin** (`admin@stbnet.test`), **H Suyit** (`suyit@rtrwnet.test`, kepala sales),
  **Teknisi** (`teknisi@stbnet.test`), **Collector** (`collector@stbnet.test`).
- Sales yang closing adalah anak buah H Suyit, dibuat di langkah 1 (**Sales Uji**).
- Pakai ODP **ODP-GLG-A** (masih kosong, 8 port).
- Generate tagihan butuh dev menjalankan perintah artisan (langkah 9 & 14) — minta ke dev kalau tidak punya akses terminal.
- Data wilayah (provinsi s/d desa) harus sudah di-seed: dev jalankan `php artisan migrate` lalu
  `php artisan db:seed --class=IndonesiaRegionSeeder`. Kalau dropdown Provinsi kosong, berarti belum.

Format catatan hasil: tulis `OK` atau apa yang terlihat beda di kolom **Hasil**.

**A. Setup sales & aturan komisi**

| # | Login | Menu → aksi | Isi / lakukan | Harus terlihat | Hasil |
|---|---|---|---|---|---|
| 1 | H Suyit | Sales > Tim Saya → **Tambah Anak Buah** | Nama `Sales Uji`, email `salesuji@rtrwnet.test`, password min 8 karakter | Toast "Anak buah berhasil ditambahkan"; Sales Uji muncul di Tim Saya | |
| 2 | Admin | Sales > Aturan Komisi → baris **Sales Uji** | Self (closing sendiri), Nominal Tetap: First Join `50.000`, Bulanan `10.000` → Simpan (konfirmasi password) | Toast "Aturan komisi berhasil disimpan" | |
| 3 | Admin | Sales > Aturan Komisi → baris **H Suyit** | Referral, Nominal Tetap: First Join `20.000`, Bulanan `5.000` → Simpan | Tersimpan | |

**B. Pitching → Mapping → Pemasangan**

| # | Login | Menu → aksi | Isi / lakukan | Harus terlihat | Hasil |
|---|---|---|---|---|---|
| 4 | Sales Uji | Client > Client Saya → **Tambah Client** | Nama `Pak Budi Uji`, HP, alamat lengkap, paket, tanggal join, foto rumah. Wilayah: biarkan default lalu pilih Kecamatan `Sanankulon`, Desa `Bendosari`. Titik lokasi → Simpan | Wilayah default sudah terisi *Jawa Timur* / *Kabupaten Blitar*; Toast "Client berhasil ditambahkan"; form **tidak** punya field ODP / IP / status | |
| 4a | Sales Uji | Form Tambah Client (sebelum simpan) | Ganti Provinsi ke provinsi lain, lalu kembalikan ke Jawa Timur | Saat provinsi diganti, Kota/Kabupaten, Kecamatan, Desa ikut kosong; Kecamatan & Desa disabled sampai level di atasnya dipilih | |
| 4b | Sales Uji | Client Saya → detail Pak Budi Uji | — | Desa/Kelurahan *Bendosari*, Kecamatan *Sanankulon*, Kota/Kabupaten *Kabupaten Blitar*, Provinsi *Jawa Timur* | |
| 4c | Sales Uji | Client Saya → edit Pak Budi Uji | Buka form edit tanpa mengubah apa-apa | Keempat dropdown wilayah langsung terisi sesuai data tersimpan | |
| 5 | Admin | Lonceng notifikasi | — | Notifikasi client baru *Pak Budi Uji* | |
| 6 | Admin | Client > Data Client → edit Pak Budi Uji | Ubah **Tgl. Jatuh Tempo Tagihan** ke tanggal 2 hari dari hari ini (1–28) → Simpan | Dropdown wilayah terisi seperti input sales; tersimpan (supaya tagihan muncul di halaman Collector) | |
| 6a | Admin | Client > Data Client → edit client lama yang kecamatannya diketik manual (mis. isian bebas) | Buka form edit, lalu Simpan tanpa mengubah wilayah | Di bawah dropdown muncul "Tersimpan: … — pilih ulang"; setelah disimpan, nilai lama **tidak hilang** | |
| 7 | Admin | Teknisi > Work Order → **Tambah Work Order** | Jenis **PSB (Pasang Baru)**, client Pak Budi Uji, teknisi `Teknisi`, jadwal besok, status Menunggu → Simpan | WO baru status *Menunggu*; Estimasi Biaya Rp100.000 | |
| 8 | Teknisi | Lonceng → Teknisi > Work Order | Buka WO Pak Budi Uji → status *Dikerjakan* → Simpan. Lalu edit lagi: status *Selesai*, Jalur ODP `ODP-GLG-A`, Port `2`, IP Router, SN Modem, Redaman `-20`, Kabel Terpakai `80`, Foto Instalasi → Simpan | Ada notifikasi WO baru; WO *Selesai* | |
| 8a | Teknisi | (negatif) WO yang sama | Coba pilih port yang sudah dipakai client lain | Error "Port ini sudah dipakai client lain" | |
| 8b | Admin | Client > Data Client → Pak Budi Uji | — | ODP-GLG-A port 2, IP Router & SN Modem terisi dari WO | |
| 8c | Teknisi | Topologi | — | Pak Budi Uji muncul di bawah ODP-GLG-A | |

**C. Tagihan bulan 1**

| # | Login | Menu → aksi | Isi / lakukan | Harus terlihat | Hasil |
|---|---|---|---|---|---|
| 9 | Dev | Terminal | `php artisan billing:generate-invoices` | "Generated N invoice(s) for period …" | |
| 10 | Admin | Billing > Invoice | Cari Pak Budi Uji | 1 invoice bulan ini, nominal = harga paket, status *Belum Bayar* | |
| 11 | Admin | Billing > List Penagihan | Tambah Pak Budi Uji ke list milik **Collector** (Tambah client manual) | Client masuk list, Ditugaskan ke Collector | |
| 12 | Collector | Collector > Tagihan Berjalan → **Catat Cash** | Bayar **sebagian** (mis. 100.000 dari 150.000) | Invoice masih *Belum Lunas*; Sales > Riwayat Komisi (Sales Uji) **belum ada** komisi | |
| 12a | Collector | Catat Cash lagi | Isi nominal **lebih** dari sisa | Error "melebihi sisa tagihan" | |
| 13 | Collector | Catat Cash lagi | Bayar **sisa** tagihan | Invoice *Lunas* | |
| 13a | Sales Uji | Sales > Riwayat Komisi | — | First Join 50.000 + Bulanan 10.000 (total 60.000), status belum dibayar | |
| 13b | H Suyit | Sales > Riwayat Komisi | — | Referral: First Join 20.000 + Bulanan 5.000; komisi Sales Uji juga terlihat (anak buah) | |

**D. Tagihan bulan 2**

| # | Login | Menu → aksi | Isi / lakukan | Harus terlihat | Hasil |
|---|---|---|---|---|---|
| 14 | Dev | Terminal | `php artisan billing:generate-invoices --month=<bulan depan> --year=<tahun>` (mis. `--month=12 --year=2026`) | Invoice bulan 2 terbentuk untuk Pak Budi Uji | |
| 14a | Dev | Terminal | Jalankan perintah yang sama sekali lagi | "Generated 0 invoice(s)" — tidak dobel | |
| 15 | Admin | Billing > Invoice → invoice bulan 2 Pak Budi Uji → **Catat Pembayaran Cash** | Bayar penuh | Invoice bulan 2 *Lunas*; Billing > Pembayaran ada baris baru | |
| 15a | Admin | Catat cash lagi di invoice bulan 2 | — | Error "sudah lunas" | |
| 16 | Sales Uji | Sales > Riwayat Komisi | — | Tambah **Bulanan 10.000** saja → total 70.000. **Tidak boleh** ada First Join kedua | |
| 17 | H Suyit | Sales > Riwayat Komisi | — | Tambah Bulanan 5.000 saja → total referral 30.000 | |

**E. Pembayaran komisi**

| # | Login | Menu → aksi | Isi / lakukan | Harus terlihat | Hasil |
|---|---|---|---|---|---|
| 18 | Admin | Sales > Riwayat Komisi | Komisi Sales Uji → **Tandai Dibayar** (semua baris) | Status *Sudah Dibayar*; leaderboard admin menampilkan Sales Uji | |
| 19 | Sales Uji | Lonceng notifikasi | — | Notifikasi komisi dibayar | |
| 20 | Sales Uji | (negatif) Riwayat Komisi | — | Tidak ada tombol Tandai Dibayar (hanya admin) | |

**Ringkasan angka yang diharapkan**

| Penerima | First Join | Bulanan (bln 1 + bln 2) | Total |
|---|---|---|---|
| Sales Uji | 50.000 | 10.000 + 10.000 | **70.000** |
| H Suyit (referral) | 20.000 | 5.000 + 5.000 | **30.000** |

**Catatan / known issue** (tidak perlu dilaporkan ulang)
- Client baru dari sales langsung berstatus **Aktif**, jadi kalau generate tagihan jalan sebelum teknisi pasang,
  client sudah ikut ditagih.
- Belum ada form untuk set password portal pelanggan, jadi bayar via portal (`/login`, Midtrans) belum bisa dites untuk client baru.
- Halaman Collector hanya menampilkan tagihan yang jatuh tempo ≤ 3 hari lagi (karena itu langkah 6).
- Desa/Kelurahan baru tampil di form & detail client; halaman Invoice, Collector, dan Work Order belum menampilkannya.
- Data wilayah versi 34 provinsi (belum ada provinsi pemekaran Papua). Desa **Kwari** (Kab. Sorong) dan
  **Jambuani** (Kab. Tambrauw) tidak ada di daftar karena kodenya dobel di data sumber.
