# Invoice / Rincian Estimasi Biaya Pengembangan
## Sistem Billing & Manajemen Jaringan RT/RW-Net (stb.nopel.cloud)

**Dasar dokumen:** `report.md` (Laporan Pengembangan Aplikasi, periode Juli 2026) — mencakup seluruh Modul A sampai Q (96 kegiatan), bukan hanya A-J seperti draf estimasi sebelumnya.

---

## 1. Dasar Tarif

| Komponen | Nilai |
|---|---|
| **Tarif jual (dipakai di invoice ini)** | **Rp 72.000/jam** |

> Tarif ditetapkan berdasarkan harga pasar untuk proyek eksternal dengan kompleksitas domain sejenis (payment gateway, FTTH, RBAC). Tarif ini turut memperhitungkan tanggung jawab sebagai arsitek sistem tunggal (payment gateway, commission engine, kalkulasi sinyal fiber, RBAC) dan risiko produksi (kesalahan billing = uang klien salah tagih).

---

## 2. Rincian per Modul

### Modul A — Data Awal & Import dari File Excel/CSV
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| A.1 | Import daftar harga paket internet (pricelist.csv) | 3 | Rp 72.000 | Rp 216.000 |
| A.2 | Import data pelanggan lama (Pelanggan STB.csv) | 4 | Rp 72.000 | Rp 288.000 |
| A.3 | Import riwayat pembayaran + deteksi periode otomatis | 6 | Rp 72.000 | Rp 432.000 |
| A.4 | Perintah cadangan data (db:dump-seeder) | 8 | Rp 72.000 | Rp 576.000 |
| | **Subtotal Modul A** | **21 jam** | | **Rp 1.512.000** |

### Modul B — Manajemen Data Pelanggan (Client)
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| B.1 | Halaman daftar pelanggan (tabel & grid) | 5 | Rp 72.000 | Rp 360.000 |
| B.2 | Form tambah/ubah/hapus pelanggan | 10 | Rp 72.000 | Rp 720.000 |
| B.3 | Pemilihan lokasi via peta interaktif | 8 | Rp 72.000 | Rp 576.000 |
| B.4 | Hierarki alamat Provinsi/Kota/Kecamatan | 8 | Rp 72.000 | Rp 576.000 |
| B.5 | Keterkaitan pelanggan dengan ODP | 4 | Rp 72.000 | Rp 288.000 |
| | **Subtotal Modul B** | **35 jam** | | **Rp 2.520.000** |

### Modul C — Komponen Tabel & Pencarian (Infrastruktur UI)
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| C.1 | Komponen tabel & grid generik (reusable. sorting) | 12 | Rp 72.000 | Rp 864.000 |
| C.2 | Pencarian real-time | 4 | Rp 72.000 | Rp 288.000 |
| C.3 | Pagination fleksibel (10/50/100/Semua) | 4 | Rp 72.000 | Rp 288.000 |
| | **Subtotal Modul C** | **20 jam** | | **Rp 1.440.000** |

### Modul D — Manajemen Paket Layanan Internet
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| D.1 | CRUD Paket Internet | 6 | Rp 72.000 | Rp 432.000 |
| | **Subtotal Modul D** | **6 jam** | | **Rp 432.000** |

### Modul E — Manajemen Pengguna & Hak Akses
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| E.1 | CRUD pengguna aplikasi | 6 | Rp 72.000 | Rp 432.000 |
| E.2 | Sistem multi-peran (multi-role) | 10 | Rp 72.000 | Rp 720.000 |
| | **Subtotal Modul E** | **16 jam** | | **Rp 1.152.000** |

### Modul F — Work Order (Perintah Kerja Teknisi)
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| F.1 | CRUD Work Order | 10 | Rp 72.000 | Rp 720.000 |
| F.2 | Pencatatan jalur instalasi OLT/ODC/ODP | 6 | Rp 72.000 | Rp 432.000 |
| F.3 | Upload foto ke Google Drive (integrasi API) | 16 | Rp 72.000 | Rp 1.152.000 |
| F.4 | Pencatatan redaman (dB) & IP router | 3 | Rp 72.000 | Rp 216.000 |
| F.5 | Sinkronisasi otomatis Work Order -> Data Pelanggan | 8 | Rp 72.000 | Rp 576.000 |
| | **Subtotal Modul F** | **43 jam** | | **Rp 3.096.000** |

### Modul G — Peta Topologi Jaringan
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| G.1 | Halaman peta topologi (Leaflet. ikon. garis penghubung) | 16 | Rp 72.000 | Rp 1.152.000 |
| G.2 | Import data topologi riil (splitter cascading Gledug Selatan) | 10 | Rp 72.000 | Rp 720.000 |
| G.3 | Import data alokasi PON Port (rekap area layanan) | 6 | Rp 72.000 | Rp 432.000 |
| G.4 | Perbaikan tampilan peta di jendela pop-up | 3 | Rp 72.000 | Rp 216.000 |
| | **Subtotal Modul G** | **35 jam** | | **Rp 2.520.000** |

### Modul H — Diagram Skematik Topologi Jaringan (Interaktif)
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| H.1 | Diagram visual jaringan (node & garis. penataan otomatis) | 20 | Rp 72.000 | Rp 1.440.000 |
| H.2 | Geser posisi node (drag & drop. tersimpan otomatis) | 8 | Rp 72.000 | Rp 576.000 |
| H.3 | Mode layar penuh (fullscreen) | 3 | Rp 72.000 | Rp 216.000 |
| H.4 | CRUD langsung dari diagram (klik kanan) | 16 | Rp 72.000 | Rp 1.152.000 |
| H.5 | Panel detail geser dari samping | 4 | Rp 72.000 | Rp 288.000 |
| H.6 | Catatan teknis per titik jaringan | 4 | Rp 72.000 | Rp 288.000 |
| H.7 | Penyederhanaan menu navigasi | 3 | Rp 72.000 | Rp 216.000 |
| | **Subtotal Modul H** | **58 jam** | | **Rp 4.176.000** |

### Modul I — Kalkulator Daya Optik (Perhitungan Sinyal Fiber)
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| I.1 | Tabel daya output per Pon Port (level OLT) | 10 | Rp 72.000 | Rp 720.000 |
| I.2 | Perhitungan rugi sinyal Splitter Ratio (1:2-1:64) | 8 | Rp 72.000 | Rp 576.000 |
| I.3 | Perhitungan rugi sinyal Splitter PLC/Tap (20:80-50:50) | 8 | Rp 72.000 | Rp 576.000 |
| I.4 | Perhitungan berantai otomatis (cascading) | 12 | Rp 72.000 | Rp 864.000 |
| I.5 | Tampilan hasil perhitungan real-time | 8 | Rp 72.000 | Rp 576.000 |
| | **Subtotal Modul I** | **46 jam** | | **Rp 3.312.000** |

### Modul J — Kualitas, Keamanan Data & Infrastruktur Pendukung
| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| J.1 | Perbaikan bug kompatibilitas database | 6 | Rp 72.000 | Rp 432.000 |
| J.2 | Integrasi Google Drive API | 10 | Rp 72.000 | Rp 720.000 |
| J.3 | Penulisan pengujian otomatis (260 skenario) | 20 | Rp 72.000 | Rp 1.440.000 |
| J.4 | Perbaikan bug redirect setelah login | 5 | Rp 72.000 | Rp 360.000 |
| | **Subtotal Modul J** | **41 jam** | | **Rp 2.952.000** |

### Modul K — Pencatatan Sambungan Client & Kabel Drop (Menu Topologi)
*(Catatan: jam pada modul ini adalah estimasi ulang — belum pernah dihitung di draf harga sebelumnya. Silakan koreksi jika ada yang perlu disesuaikan.)*

| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| K.1 | Form sambungan client per titik ODP | 6 | Rp 72.000 | Rp 432.000 |
| K.2 | Upload foto instalasi ke Google Drive | 8 | Rp 72.000 | Rp 576.000 |
| K.3 | Pencatatan pemakaian kabel | 3 | Rp 72.000 | Rp 216.000 |
| K.4 | Perhitungan otomatis redaman dari kabel terpakai | 8 | Rp 72.000 | Rp 576.000 |
| K.5 | Catatan sambungan/splice kabel | 2 | Rp 72.000 | Rp 144.000 |
| K.6 | Titik koordinat rumah client | 2 | Rp 72.000 | Rp 144.000 |
| | **Subtotal Modul K** | **29 jam** | | **Rp 2.088.000** |

### Modul L — Sales & Komisi (Hierarki Kepala/Referral)
*(Catatan: jam pada modul ini adalah estimasi ulang — belum pernah dihitung di draf harga sebelumnya. Silakan koreksi jika ada yang perlu disesuaikan.)*

| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| L.1 | Halaman kelola hierarki sales (kepala & referral) | 8 | Rp 72.000 | Rp 576.000 |
| L.2 | Validasi hierarki 1 level | 6 | Rp 72.000 | Rp 432.000 |
| L.3 | Halaman Aturan Komisi | 8 | Rp 72.000 | Rp 576.000 |
| L.4 | Halaman Riwayat Komisi | 3 | Rp 72.000 | Rp 216.000 |
| L.5 | Sinkronisasi otomatis dengan data Pengguna | 2 | Rp 72.000 | Rp 144.000 |
| L.6 | Kalkulator persentase di form Aturan Komisi | 6 | Rp 72.000 | Rp 432.000 |
| L.7 | Riwayat Komisi dibatasi per pemilik + gaya mutasi rekening | 8 | Rp 72.000 | Rp 576.000 |
| | **Subtotal Modul L** | **41 jam** | | **Rp 2.952.000** |

### Modul M — Kontrol Akses per Role (Menu, Halaman & Data)
*(Catatan: jam pada modul ini adalah estimasi ulang — belum pernah dihitung di draf harga sebelumnya. Silakan koreksi jika ada yang perlu disesuaikan.)*

| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| M.1 | Sistem pembatas akses per halaman | 8 | Rp 72.000 | Rp 576.000 |
| M.2 | Menu sidebar otomatis menyesuaikan role | 6 | Rp 72.000 | Rp 432.000 |
| M.3 | Halaman Tidak Punya Akses (403) | 2 | Rp 72.000 | Rp 144.000 |
| M.4 | Data Client dibatasi per Sales pemilik | 10 | Rp 72.000 | Rp 720.000 |
| M.5 | Data Work Order dibatasi per Teknisi yang ditugaskan | 10 | Rp 72.000 | Rp 720.000 |
| M.6 | Jejak audit Terakhir Diedit Oleh di Topologi | 3 | Rp 72.000 | Rp 216.000 |
| M.7 | Menu Billing dibatasi khusus Admin | 5 | Rp 72.000 | Rp 360.000 |
| | **Subtotal Modul M** | **44 jam** | | **Rp 3.168.000** |

### Modul N — Billing & Pembayaran Otomatis (Invoice, Gateway, Komisi)
*(Catatan: jam pada modul ini adalah estimasi ulang — belum pernah dihitung di draf harga sebelumnya. Silakan koreksi jika ada yang perlu disesuaikan.)*

| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| N.1 | Generate invoice bulanan otomatis | 8 | Rp 72.000 | Rp 576.000 |
| N.2 | Integrasi payment gateway (Midtrans) yang mudah diganti | 16 | Rp 72.000 | Rp 1.152.000 |
| N.3 | Webhook otomatis update status pembayaran | 12 | Rp 72.000 | Rp 864.000 |
| N.4 | Pencatatan pembayaran tunai (cash) | 5 | Rp 72.000 | Rp 360.000 |
| N.5 | Komisi sales tercipta otomatis | 12 | Rp 72.000 | Rp 864.000 |
| N.6 | Tanggal jatuh tempo tagihan per pelanggan | 2 | Rp 72.000 | Rp 144.000 |
| N.7 | Reminder otomatis H-3 ke kolektor | 6 | Rp 72.000 | Rp 432.000 |
| N.8 | Sistem penugasan penagihan per tagihan | 10 | Rp 72.000 | Rp 720.000 |
| | **Subtotal Modul N** | **71 jam** | | **Rp 5.112.000** |

### Modul O — Penyempurnaan Billing, Komisi & Client (Lanjutan)
*(Catatan: jam pada modul ini adalah estimasi ulang — belum pernah dihitung di draf harga sebelumnya. Silakan koreksi jika ada yang perlu disesuaikan.)*

| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| O.1 | Perbaikan & penyederhanaan form splitter di diagram Topologi | 2 | Rp 72.000 | Rp 144.000 |
| O.2 | ODC bertingkat (cascading) di diagram Topologi | 12 | Rp 72.000 | Rp 864.000 |
| O.3 | Kolom Sales di tabel Invoice. Pembayaran & Collector | 2 | Rp 72.000 | Rp 144.000 |
| O.4 | Pembayaran tagihan borongan/dimuka | 14 | Rp 72.000 | Rp 1.008.000 |
| O.5 | Perbaikan status lunas untuk pembayaran sebagian | 5 | Rp 72.000 | Rp 360.000 |
| O.6 | Mekanisme ganti paket tanpa mengubah histori tagihan lama | 8 | Rp 72.000 | Rp 576.000 |
| O.7 | Penghapusan data client dinonaktifkan | 2 | Rp 72.000 | Rp 144.000 |
| O.8 | Halaman kelola client khusus staf sales (/sales/clients) | 8 | Rp 72.000 | Rp 576.000 |
| O.9 | Upload foto client - banyak sekaligus & dari kamera HP | 12 | Rp 72.000 | Rp 864.000 |
| O.10 | Komisi First Join jadi pasca-bayar | 6 | Rp 72.000 | Rp 432.000 |
| O.11 | Dashboard Komisi (ringkasan & grafik) | 16 | Rp 72.000 | Rp 1.152.000 |
| O.12 | Menu Finance (kerangka awal) | 3 | Rp 72.000 | Rp 216.000 |
| | **Subtotal Modul O** | **90 jam** | | **Rp 6.480.000** |

### Modul P — Tim Sales Mandiri untuk Kepala Sales (Self-Service)
*(Catatan: jam pada modul ini adalah estimasi ulang — belum pernah dihitung di draf harga sebelumnya. Silakan koreksi jika ada yang perlu disesuaikan.)*

| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| P.1 | Halaman baru Tim Saya khusus staf sales | 6 | Rp 72.000 | Rp 432.000 |
| P.2 | Kepala sales bisa menambahkan anak buah sendiri | 6 | Rp 72.000 | Rp 432.000 |
| P.3 | Pembatasan: hanya kepala yang boleh merekrut | 2 | Rp 72.000 | Rp 144.000 |
| P.4 | Riwayat Komisi kepala kini menyertakan komisi anak buah | 5 | Rp 72.000 | Rp 360.000 |
| P.5 | Ringkasan Komisi per Anak Buah di dashboard | 5 | Rp 72.000 | Rp 360.000 |
| P.6 | Label kepemilikan pada tiap baris riwayat komisi | 2 | Rp 72.000 | Rp 144.000 |
| | **Subtotal Modul P** | **26 jam** | | **Rp 1.872.000** |

### Modul Q — Penyambungan Client ke Port ODP & Penyempurnaan Diagram Topologi
*(Catatan: jam pada modul ini adalah estimasi ulang — belum pernah dihitung di draf harga sebelumnya. Silakan koreksi jika ada yang perlu disesuaikan.)*

| Kode | Kegiatan | Jam | Tarif/Jam | Subtotal |
|---|---|---:|---:|---:|
| Q.1 | Client otomatis tampil sebagai node baru di diagram Topologi | 14 | Rp 72.000 | Rp 1.008.000 |
| Q.2 | Pemilihan Port ODP & pencatatan panjang kabel di form Client | 14 | Rp 72.000 | Rp 1.008.000 |
| Q.3 | Validasi port ODP: tidak bisa dobel pakai / melebihi kapasitas | 6 | Rp 72.000 | Rp 432.000 |
| Q.4 | Pencatatan port & panjang kabel juga dari laporan Work Order | 6 | Rp 72.000 | Rp 432.000 |
| Q.5 | Informasi port & panjang kabel ditampilkan di halaman Data Client | 2 | Rp 72.000 | Rp 144.000 |
| Q.6 | Kapasitas port ODP/ODC otomatis ikut rasio splitter | 2 | Rp 72.000 | Rp 144.000 |
| Q.7 | Perbaikan bug geser (drag & drop) pada node client | 5 | Rp 72.000 | Rp 360.000 |
| Q.8 | ID Pelanggan disederhanakan memakai ID sistem | 3 | Rp 72.000 | Rp 216.000 |
| Q.9 | Form Client dikelompokkan jadi 3 bagian | 3 | Rp 72.000 | Rp 216.000 |
| Q.10 | Update data referensi pelanggan dari rekap terbaru | 2 | Rp 72.000 | Rp 144.000 |
| | **Subtotal Modul Q** | **57 jam** | | **Rp 4.104.000** |

---

## 3. Rekapitulasi

| Modul | Jam | Biaya |
|---|---:|---:|
| A — Data Awal & Import dari File Excel/CSV | 21 | Rp 1.512.000 |
| B — Manajemen Data Pelanggan (Client) | 35 | Rp 2.520.000 |
| C — Komponen Tabel & Pencarian (Infrastruktur UI) | 20 | Rp 1.440.000 |
| D — Manajemen Paket Layanan Internet | 6 | Rp 432.000 |
| E — Manajemen Pengguna & Hak Akses | 16 | Rp 1.152.000 |
| F — Work Order (Perintah Kerja Teknisi) | 43 | Rp 3.096.000 |
| G — Peta Topologi Jaringan | 35 | Rp 2.520.000 |
| H — Diagram Skematik Topologi Jaringan (Interaktif) | 58 | Rp 4.176.000 |
| I — Kalkulator Daya Optik (Perhitungan Sinyal Fiber) | 46 | Rp 3.312.000 |
| J — Kualitas. Keamanan Data & Infrastruktur Pendukung | 41 | Rp 2.952.000 |
| K — Pencatatan Sambungan Client & Kabel Drop (Menu Topologi) *(estimasi ulang)* | 29 | Rp 2.088.000 |
| L — Sales & Komisi (Hierarki Kepala/Referral) *(estimasi ulang)* | 41 | Rp 2.952.000 |
| M — Kontrol Akses per Role (Menu. Halaman & Data) *(estimasi ulang)* | 44 | Rp 3.168.000 |
| N — Billing & Pembayaran Otomatis (Invoice. Gateway. Komisi) *(estimasi ulang)* | 71 | Rp 5.112.000 |
| O — Penyempurnaan Billing. Komisi & Client (Lanjutan) *(estimasi ulang)* | 90 | Rp 6.480.000 |
| P — Tim Sales Mandiri untuk Kepala Sales (Self-Service) *(estimasi ulang)* | 26 | Rp 1.872.000 |
| Q — Penyambungan Client ke Port ODP & Penyempurnaan Diagram Topologi *(estimasi ulang)* | 57 | Rp 4.104.000 |
| **TOTAL** | **679 jam** | **Rp 48.888.000** |

Setara **≈ 3.9 bulan kerja penuh** (173,3 jam/bulan).

---

## 4. Harga Akhir & Diskon

| Komponen | Nilai |
|---|---:|
| Harga normal (679 jam × Rp 72.000/jam) | Rp 48.888.000 |
| Diskon | 50% |
| **Harga akhir** | **Rp 24.444.000** |

> **Disclaimer:** Harga akhir di atas hanya mencakup jasa pengembangan aplikasi (Modul A–Q) sesuai rincian pada dokumen ini; Modul R–AF pada bagian 5 diberikan sebagai diskon 100% (tidak ditagihkan). Belum termasuk biaya domain, hosting/server, SSL, layanan pihak ketiga (mis. payment gateway, Google Drive API), maupun biaya operasional lain di luar cakupan pengembangan.

---

## 5. Pekerjaan Tambahan — Diskon 100% (Tidak Ditagihkan)

Selain Modul A–Q di atas, pekerjaan berikut juga telah diselesaikan dan sudah berjalan di aplikasi. Modul R–AF ini diberikan sebagai **diskon 100%**: nilainya dihitung dengan tarif yang sama (Rp 72.000/jam) lalu **dicoret**, sehingga **tidak masuk ke total** dan **tidak menambah harga akhir** di bagian 4.

### Modul R — List Penagihan & Penyempurnaan Billing
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| R.1 | Kelola "List Penagihan" (tambah/ubah/hapus list, tentukan kolektornya) | 4 | ~~Rp 288.000~~ |
| R.2 | Isi list: semua client dari satu sales sekaligus atau pilih manual; satu client hanya di satu list; keluarkan client dari list | 6 | ~~Rp 432.000~~ |
| R.3 | Migrasi dari penugasan per-tagihan (N.8) ke penugasan berbasis list | 4 | ~~Rp 288.000~~ |
| R.4 | Halaman tugas kolektor berbasis list, dengan statistik (total tugas, lunas/belum, setoran tunai, estimasi komisi) | 6 | ~~Rp 432.000~~ |
| R.5 | Pilih banyak baris invoice sekaligus (Shift/Ctrl + klik) untuk aksi massal | 4 | ~~Rp 288.000~~ |
| R.6 | Filter invoice: status, periode, sales, kolektor, plus tombol reset | 4 | ~~Rp 288.000~~ |
| R.7 | Detail client: kolom kolektor, info port ODP diperkaya (redaman/daya akhir, catatan sambungan) | 3 | ~~Rp 216.000~~ |
| R.8 | Nama port ODP otomatis terisi dari nama client tanpa menimpa label manual | 2 | ~~Rp 144.000~~ |
| R.9 | Tempel link share-location WhatsApp/Google Maps, koordinat & pin peta terisi otomatis | 3 | ~~Rp 216.000~~ |
| R.10 | Penyesuaian menu per role (Komplain & Laporan khusus admin; menu yang tidak relevan disembunyikan) | 2 | ~~Rp 144.000~~ |

### Modul S — Penyempurnaan Kanvas Topologi & SN Modem
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| S.1 | Latar grid ala draw.io dan node otomatis menempel ke grid (snap to grid) | 4 | ~~Rp 288.000~~ |
| S.2 | Tinggi kanvas menyesuaikan layar dan diagram otomatis di tengah saat dibuka | 3 | ~~Rp 216.000~~ |
| S.3 | Zoom in/out lewat tombol dan Ctrl/Cmd + scroll dari posisi kursor | 5 | ~~Rp 360.000~~ |
| S.4 | Geser tampilan ala Figma (klik-tahan di area kosong, scroll/trackpad) tanpa scrollbar | 4 | ~~Rp 288.000~~ |
| S.5 | Pilih banyak node (Shift/Ctrl + klik atau tarik kotak seleksi) dan geser bersamaan | 8 | ~~Rp 576.000~~ |
| S.6 | Posisi node client tersimpan permanen | 3 | ~~Rp 216.000~~ |
| S.7 | SN Modem: field di Work Order & data client, tersalin otomatis saat WO selesai, tampil di panel topologi | 5 | ~~Rp 360.000~~ |

### Modul T — Notifikasi In-App
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| T.1 | Penyimpanan notifikasi dengan format seragam, tersedia di semua halaman staf | 4 | ~~Rp 288.000~~ |
| T.2 | Ikon lonceng di header: badge belum dibaca, daftar notifikasi, klik langsung ke halaman terkait | 5 | ~~Rp 360.000~~ |
| T.3 | Tandai dibaca per notifikasi dan tandai semua sudah dibaca | 2 | ~~Rp 144.000~~ |
| T.4 | Notifikasi ke teknisi saat ditugaskan Work Order | 1 | ~~Rp 72.000~~ |
| T.5 | Notifikasi ke sales saat komisinya ditandai dibayar | 1 | ~~Rp 72.000~~ |
| T.6 | Notifikasi ke seluruh admin saat ada komplain baru | 1 | ~~Rp 72.000~~ |
| T.7 | Ringkasan harian tagihan jatuh tempo ke tiap kolektor, terjadwal otomatis pukul 08:00 | 4 | ~~Rp 288.000~~ |

### Modul U — Laporan Performa Sales (Admin)
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| U.1 | Tabel performa seluruh sales: jumlah client, komisi periode, total komisi, lunas/menunggu, revenue, setoran | 8 | ~~Rp 576.000~~ |
| U.2 | Filter tahun & bulan, tren otomatis bulanan (setahun) atau harian (sebulan) | 5 | ~~Rp 360.000~~ |
| U.3 | Grafik tren komisi dan tren revenue | 2 | ~~Rp 144.000~~ |
| U.4 | Ringkasan: sales aktif, total komisi, potensi bulan ini, komisi menunggu dibayar | 2 | ~~Rp 144.000~~ |

### Modul V — Landing Page & Portal Pelanggan
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| V.1 | Landing page publik (hero, keunggulan, daftar paket aktif langsung dari database, ajakan bertindak) | 6 | ~~Rp 432.000~~ |
| V.2 | Login pelanggan dengan no. HP + password (sesi terpisah dari staf, dibatasi 5 percobaan/menit) | 5 | ~~Rp 360.000~~ |
| V.3 | Tata letak portal pelanggan (navigasi, keluar, kembali ke beranda) | 2 | ~~Rp 144.000~~ |
| V.4 | Dashboard tagihan berjalan dan riwayat pembayaran pelanggan | 5 | ~~Rp 360.000~~ |
| V.5 | Bayar online dari portal (Midtrans Snap, hanya untuk tagihan milik sendiri) | 3 | ~~Rp 216.000~~ |
| V.6 | Halaman profil dan ganti password pelanggan | 3 | ~~Rp 216.000~~ |

### Modul W — Keluhan / Komplain
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| W.1 | Halaman keluhan di portal pelanggan (buat keluhan + pantau status) | 4 | ~~Rp 288.000~~ |
| W.2 | Halaman komplain staf (statistik per status, tabel & grid) | 3 | ~~Rp 216.000~~ |
| W.3 | Admin mencatat komplain atas nama pelanggan (laporan via telepon/WA) | 2 | ~~Rp 144.000~~ |
| W.4 | Admin mengubah status komplain (Baru → Diproses → Selesai) | 2 | ~~Rp 144.000~~ |

### Modul X — Data Teknisi & Rekap Tagihan
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| X.1 | Halaman Data Teknisi: daftar teknisi beserta beban work order (pending, dikerjakan, selesai) | 4 | ~~Rp 288.000~~ |
| X.2 | Admin mengubah jenis teknisi (maintenance / PSB) | 1 | ~~Rp 72.000~~ |
| X.3 | Rekap tagihan per kolektor per periode (jumlah tagihan, lunas/belum, % tertagih, setoran tunai) | 6 | ~~Rp 432.000~~ |

### Modul Y — Finance (Isi Menu dari Kerangka O.12)
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| Y.1 | Struktur data pengeluaran operasional dengan kategori tetap | 2 | ~~Rp 144.000~~ |
| Y.2 | Halaman Operasional: filter bulan, ringkasan per kategori, tabel & grid | 5 | ~~Rp 360.000~~ |
| Y.3 | Tambah/ubah/hapus pengeluaran, upload bukti/nota ke Google Drive | 5 | ~~Rp 360.000~~ |
| Y.4 | Dashboard Finance: pemasukan vs pengeluaran per bulan, laba bersih, piutang, rincian per metode bayar & kategori | 8 | ~~Rp 576.000~~ |

### Modul Z — Pengujian Otomatis Tambahan
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| Z.1 | Pengujian otomatis untuk Modul R–Y (±86 skenario) | 14 | ~~Rp 1.008.000~~ |

### Modul AA — Dashboard, Panduan & Kenyamanan Pakai
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| AA.1 | Dashboard berbeda per role (admin, sales, teknisi, collector) | 10 | ~~Rp 720.000~~ |
| AA.2 | Dashboard utama & Finance interaktif (KPI pembanding, grafik tooltip, toggle 6/12 bulan, progres penagihan, daftar Perlu Perhatian) | 14 | ~~Rp 1.008.000~~ |
| AA.3 | Halaman Panduan per role dengan pencarian | 8 | ~~Rp 576.000~~ |
| AA.4 | Tombol tema terang / gelap / ikuti sistem (admin, portal, landing) | 3 | ~~Rp 216.000~~ |
| AA.5 | Timeline riwayat aktivitas pelanggan (tagihan, pembayaran, work order) | 6 | ~~Rp 432.000~~ |
| AA.6 | Tombol Ganti SSID & Password WiFi di portal pelanggan | 2 | ~~Rp 144.000~~ |
| | **Subtotal Modul AA** | **43 jam** | ~~**Rp 3.096.000**~~ |

### Modul AB — Keamanan & Keandalan
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| AB.1 | 2FA wajib per role (REQUIRE_2FA_ROLES) | 4 | ~~Rp 288.000~~ |
| AB.2 | Konfirmasi password untuk aksi sensitif (aturan komisi, ganti paket, kosongkan log, impersonate) | 4 | ~~Rp 288.000~~ |
| AB.3 | Perbaikan akses lewat tunnel HTTPS (data tersimpan tapi layar tidak berubah) + throttle login anti-spoof IP | 5 | ~~Rp 360.000~~ |
| AB.4 | Pencegahan pembayaran tercatat dobel | 3 | ~~Rp 216.000~~ |
| AB.5 | Pesan error & validasi berbahasa Indonesia | 3 | ~~Rp 216.000~~ |
| AB.6 | Refresh otomatis yang hemat kuota (jeda saat form terbuka / tab tidak aktif) | 5 | ~~Rp 360.000~~ |
| AB.7 | Perbaikan halaman peta yang crash di server rendering (SSR) | 2 | ~~Rp 144.000~~ |
| | **Subtotal Modul AB** | **26 jam** | ~~**Rp 1.872.000**~~ |

### Modul AC — Work Order & Biaya Lanjutan
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| AC.1 | Biaya WO otomatis: PSB Rp100.000 + Rp400.000/km kabel; maintenance dari daftar item kerusakan | 8 | ~~Rp 576.000~~ |
| AC.2 | Master Daftar Kerusakan (item biaya maintenance) | 4 | ~~Rp 288.000~~ |
| AC.3 | Teknisi berpasangan (2 orang per work order) | 3 | ~~Rp 216.000~~ |
| | **Subtotal Modul AC** | **15 jam** | ~~**Rp 1.080.000**~~ |

### Modul AD — Wilayah Lengkap sampai Desa/Kelurahan
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| AD.1 | Data wilayah seluruh Indonesia sampai desa/kelurahan + seeder | 8 | ~~Rp 576.000~~ |
| AD.2 | Dropdown 4 tingkat (provinsi → desa) dengan default Jawa Timur / Kab. Blitar | 4 | ~~Rp 288.000~~ |
| AD.3 | Kompatibilitas data alamat lama (nilai tersimpan tidak hilang) | 2 | ~~Rp 144.000~~ |
| | **Subtotal Modul AD** | **14 jam** | ~~**Rp 1.008.000**~~ |

### Modul AE — Developer Mode (Khusus Admin)
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| AE.1 | Error Log: baca file log, filter file & level, pencarian, kosongkan log | 6 | ~~Rp 432.000~~ |
| AE.2 | Detail error: exception, penyebab, konteks request, stack trace, cuplikan source code | 8 | ~~Rp 576.000~~ |
| AE.3 | Tombol Copy Detail & Copy Raw untuk debugging | 1 | ~~Rp 72.000~~ |
| AE.4 | Konteks request (URL, method, route, IP, user) otomatis di setiap error | 2 | ~~Rp 144.000~~ |
| AE.5 | User Impersonation: login sebagai user lain + banner Kembali ke Admin + jejak di log | 6 | ~~Rp 432.000~~ |
| AE.6 | Penataan ulang menu sidebar per role (tanpa menu dobel) | 4 | ~~Rp 288.000~~ |
| | **Subtotal Modul AE** | **27 jam** | ~~**Rp 1.944.000**~~ |

### Modul AF — Perbaikan Alur Lapangan (Hasil Evaluasi Sales / Collector / Teknisi)
| Kode | Kegiatan | Jam | Nilai (didiskon 100%) |
|---|---|---:|---:|
| AF.1 | Status client Menunggu Pasang → otomatis Aktif setelah WO PSB selesai (tidak ditagih sebelum dipasang) | 4 | ~~Rp 288.000~~ |
| AF.2 | Halaman collector: kolom desa, filter per desa, tombol Semua belum lunas | 4 | ~~Rp 288.000~~ |
| AF.3 | Label menu lebih jelas + penjelasan singkat di layar (komisi, pemasangan, setoran) | 2 | ~~Rp 144.000~~ |
| AF.4 | Kontrol setoran tunai: uang belum disetor per collector + Terima Setoran tercatat (siapa & kapan) | 6 | ~~Rp 432.000~~ |
| AF.5 | Kirim bukti pembayaran ke pelanggan via WhatsApp | 2 | ~~Rp 144.000~~ |
| | **Subtotal Modul AF** | **18 jam** | ~~**Rp 1.296.000**~~ |

### Rekap Diskon (tidak masuk total)

| Bagian | Jam | Nilai |
|---|---:|---:|
| Modul R–Z | 185 | ~~Rp 13.320.000~~ |
| Modul AA — Dashboard, Panduan & Kenyamanan Pakai | 43 | ~~Rp 3.096.000~~ |
| Modul AB — Keamanan & Keandalan | 26 | ~~Rp 1.872.000~~ |
| Modul AC — Work Order & Biaya Lanjutan | 15 | ~~Rp 1.080.000~~ |
| Modul AD — Wilayah Lengkap sampai Desa/Kelurahan | 14 | ~~Rp 1.008.000~~ |
| Modul AE — Developer Mode (Khusus Admin) | 27 | ~~Rp 1.944.000~~ |
| Modul AF — Perbaikan Alur Lapangan (Hasil Evaluasi Sales / Collector / Teknisi) | 18 | ~~Rp 1.296.000~~ |
| **Total nilai yang didiskon** | **328 jam** | ~~**Rp 23.616.000**~~ |

> Nilai di atas hanya sebagai informasi besarnya pekerjaan tambahan. **Harga akhir tetap Rp 24.444.000** (bagian 4).
