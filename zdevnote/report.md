# Laporan Pengembangan Aplikasi
## Sistem Billing & Manajemen Jaringan RT/RW-Net (stb.nopel.cloud)

**Tanggal Laporan:** 19 Juli 2026 (diperbarui 12 Agustus 2026, mencakup Modul A–Q). Pekerjaan setelahnya (Modul R–Z) tercatat di `PRICING.md` bagian 5 dan log harian di `tasks.md`.
**Jenis Aplikasi:** Aplikasi web internal untuk mengelola pelanggan, tagihan, jaringan internet (FTTH), dan tim lapangan (sales & teknisi)
**Teknologi:** Laravel 13 (backend), Vue 3 + Inertia (tampilan), MySQL (database) adjustable

---

## Cara Membaca Laporan Ini

Setiap fitur dikelompokkan berdasarkan **modul** (area kerja dalam aplikasi). Setiap baris pada tabel detail berisi satu kegiatan pengembangan yang bisa dihitung sebagai satu item pekerjaan.

Kolom **Tingkat Kompleksitas** menggambarkan seberapa banyak usaha (waktu, logika, dan risiko kesalahan) yang dibutuhkan untuk mengerjakan fitur tersebut:

| Tingkat | Arti |
|---|---|
| 🟢 Sederhana | Pekerjaan standar, pola sudah umum, risiko rendah |
| 🟡 Menengah | Melibatkan beberapa bagian sistem sekaligus (database + tampilan + aturan bisnis) |
| 🔴 Kompleks | Melibatkan logika perhitungan/algoritma khusus, integrasi pihak ketiga, atau data real yang sensitif |

---

## Ringkasan Modul

| No | Modul | Jumlah Kegiatan | Kompleksitas Dominan |
|---|---|---|---|
| A | Data Awal & Import dari File Excel/CSV | 4 | 🟡 Menengah |
| B | Manajemen Data Pelanggan (Client) | 5 | 🟡 Menengah |
| C | Komponen Tabel & Pencarian (dipakai di seluruh aplikasi) | 3 | 🟡 Menengah |
| D | Manajemen Paket Layanan Internet | 1 | 🟢 Sederhana |
| E | Manajemen Pengguna & Hak Akses | 2 | 🟡 Menengah |
| F | Work Order (Perintah Kerja Teknisi) | 5 | 🔴 Kompleks |
| G | Peta Topologi Jaringan | 4 | 🔴 Kompleks |
| H | Diagram Skematik Topologi Jaringan (Interaktif) | 7 | 🔴 Kompleks |
| I | Kalkulator Daya Optik (Perhitungan Sinyal Fiber) | 5 | 🔴 Kompleks |
| J | Kualitas, Keamanan Data & Infrastruktur Pendukung | 4 | 🟡 Menengah |
| K | Pencatatan Sambungan Client & Kabel Drop (di Menu Topologi) | 6 | 🔴 Kompleks |
| L | Sales & Komisi (Hierarki Kepala/Referral) | 7 | 🟡 Menengah |
| M | Kontrol Akses per Role (Menu, Halaman & Data) | 7 | 🔴 Kompleks |
| N | Billing & Pembayaran Otomatis (Invoice, Gateway, Komisi) | 8 | 🔴 Kompleks |
| O | Penyempurnaan Billing, Komisi & Client (Lanjutan) | 12 | 🔴 Kompleks |
| P | Tim Sales Mandiri untuk Kepala Sales (Self-Service) | 6 | 🟡 Menengah |
| Q | Penyambungan Client ke Port ODP & Penyempurnaan Diagram Topologi (Lanjutan) | 10 | 🔴 Kompleks |
| **Total** | | **96 kegiatan** | |

---

## A. Data Awal & Import dari File Excel/CSV

Menyiapkan aplikasi agar langsung terisi data asli perusahaan saat pertama kali dijalankan, tanpa perlu input ulang manual satu per satu.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| A.1 | Import daftar harga paket internet | Data dari file `pricelist.csv` otomatis masuk ke database saat aplikasi disiapkan | 🟢 Sederhana |
| A.2 | Import data pelanggan lama | Data dari file `Pelanggan STB.csv` otomatis masuk sebagai data pelanggan awal | 🟢 Sederhana |
| A.3 | Import riwayat pembayaran dengan deteksi periode otomatis | Sistem membaca file riwayat pembayaran WhatsApp/CSV dan **otomatis mendeteksi pergantian bulan** (saat urutan kode pelanggan kembali ke awal, dianggap sudah masuk bulan berikutnya) | 🟡 Menengah |
| A.4 | Perintah cadangan data (`db:dump-seeder`) | Tools untuk mengambil "foto" seluruh isi database saat ini dan mengubahnya jadi file yang bisa dipakai untuk memulihkan/mereplikasi data kapan saja | 🟡 Menengah |

---

## B. Manajemen Data Pelanggan (Client)

Halaman inti untuk sales/admin mengelola seluruh data pelanggan.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| B.1 | Halaman daftar pelanggan | Menampilkan seluruh pelanggan, bisa beralih tampilan antara **tabel** dan **kartu (grid)** | 🟢 Sederhana |
| B.2 | Form tambah/ubah/hapus pelanggan | CRUD lengkap data pelanggan | 🟡 Menengah |
| B.3 | Pemilihan lokasi via peta | Sales memilih titik lokasi rumah pelanggan langsung di peta interaktif, otomatis tersimpan sebagai koordinat | 🟡 Menengah |
| B.4 | Hierarki alamat wilayah | Input alamat mengikuti struktur Provinsi → Kota → Kecamatan | 🟡 Menengah |
| B.5 | Keterkaitan pelanggan dengan titik jaringan (ODP) | Setiap pelanggan bisa dihubungkan ke titik distribusi jaringan (ODP) terdekat | 🟡 Menengah |

---

## C. Komponen Tabel & Pencarian (Infrastruktur UI)

Komponen ini dibangun sekali lalu **dipakai ulang di hampir semua halaman data** (pelanggan, paket, pengguna, ODC, ODP, dll) — jadi menghemat waktu pengerjaan halaman-halaman berikutnya.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| C.1 | Komponen tabel & grid generik | Bisa diurutkan per kolom (sorting), dipakai ulang di banyak halaman | 🟡 Menengah |
| C.2 | Pencarian langsung (real-time) | Hasil pencarian muncul saat mengetik, tanpa perlu klik tombol cari | 🟢 Sederhana |
| C.3 | Pagination fleksibel | Pilihan jumlah data per halaman: 10 / 50 / 100 / Semua | 🟢 Sederhana |

---

## D. Manajemen Paket Layanan Internet

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| D.1 | CRUD Paket Internet | Tambah, ubah, hapus, dan lihat daftar paket layanan (nama, harga, deskripsi) | 🟢 Sederhana |

---

## E. Manajemen Pengguna & Hak Akses

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| E.1 | CRUD pengguna aplikasi | Tambah/ubah/hapus akun staf yang bisa login | 🟢 Sederhana |
| E.2 | Sistem multi-peran (multi-role) | Satu akun staf **bisa punya lebih dari satu peran sekaligus** (misalnya jadi Sales sekaligus Teknisi) — bukan sistem satu-akun-satu-peran seperti biasanya | 🟡 Menengah |

---

## F. Work Order (Perintah Kerja Teknisi)

Modul untuk tim teknisi mencatat hasil pekerjaan pemasangan/perbaikan di lapangan.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| F.1 | CRUD Work Order | Perintah kerja pemasangan baru maupun maintenance, lengkap dengan status pengerjaan | 🟡 Menengah |
| F.2 | Pencatatan jalur instalasi | Teknisi mencatat jalur OLT → ODC → ODP yang dipasang untuk pelanggan tersebut | 🟡 Menengah |
| F.3 | Upload foto hasil kerja ke Google Drive | Foto bukti kerja diunggah langsung tersimpan rapi di Google Drive (integrasi API pihak ketiga) | 🔴 Kompleks |
| F.4 | Pencatatan data teknis | Redaman sinyal (dB) dan alamat IP router hasil pemasangan | 🟢 Sederhana |
| F.5 | Sinkronisasi otomatis Work Order → Data Pelanggan | Begitu status pekerjaan selesai, **data ODP dan IP router otomatis tersalin ke profil pelanggan** — sales tidak perlu input ulang data teknis secara manual | 🔴 Kompleks |

---

## G. Peta Topologi Jaringan

Visualisasi jaringan fiber optik perusahaan di atas peta asli (Leaflet Maps).

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| G.1 | Halaman peta topologi jaringan | Menampilkan struktur OLT → ODC → ODP → Pelanggan di atas peta, dengan ikon warna berbeda tiap level dan garis penghubung | 🔴 Kompleks |
| G.2 | Import data topologi jaringan riil (area Gledug Selatan) | Data jalur splitter jaringan asli di lapangan (termasuk percabangan bertingkat/cascading) dimasukkan ke sistem | 🔴 Kompleks |
| G.3 | Import data alokasi PON Port (rekap area layanan) | Data pemetaan 7 titik ODC ke port OLT dari rekap data lapangan | 🟡 Menengah |
| G.4 | Perbaikan tampilan peta di dalam jendela pop-up | Perbaikan bug: peta yang sebelumnya tampil menimpa/menutupi jendela form input | 🟢 Sederhana |

---

## H. Diagram Skematik Topologi Jaringan (Interaktif)

Halaman baru berupa **diagram visual node-dan-garis** (mirip aplikasi simulasi jaringan profesional), dibangun sebagai alternatif tampilan peta yang lebih ringkas dan mudah dikelola — **kini menjadi halaman Topologi utama menggantikan versi peta**.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| H.1 | Diagram visual jaringan (node & garis) | Struktur OLT/ODC/ODP digambar sebagai kotak-kotak terhubung garis, disusun otomatis rapi berjenjang | 🔴 Kompleks |
| H.2 | Geser posisi node (drag & drop) | Posisi tiap node bisa digeser bebas dan otomatis tersimpan ke database | 🟡 Menengah |
| H.3 | Mode layar penuh (fullscreen) | Diagram bisa ditampilkan penuh satu layar untuk kenyamanan saat presentasi/pengecekan | 🟢 Sederhana |
| H.4 | CRUD langsung dari diagram (klik kanan) | Tambah/ubah/hapus OLT, ODC, maupun ODP langsung dari kanvas diagram lewat menu klik-kanan, tanpa berpindah halaman | 🔴 Kompleks |
| H.5 | Panel detail geser dari samping | Info lengkap tiap node ditampilkan di panel yang muncul dari sisi kanan layar saat diklik | 🟢 Sederhana |
| H.6 | Catatan teknis per titik jaringan | Field catatan bebas (teks) tersedia di setiap OLT/ODC/ODP untuk mencatat hal-hal khusus di lapangan | 🟢 Sederhana |
| H.7 | Penyederhanaan menu navigasi | Menu OLT, ODC, ODP, dan peta Topologi lama disembunyikan dari sidebar — cukup **1 menu "Topologi"** yang mencakup semuanya | 🟢 Sederhana |

---

## I. Kalkulator Daya Optik (Perhitungan Sinyal Fiber)

Fitur perhitungan otomatis kekuatan sinyal fiber optik yang menurun setiap melewati alat pembagi sinyal (splitter), agar tim teknis tahu apakah sinyal di ujung jaringan masih layak pakai — **tanpa perlu hitung manual dengan kalkulator/Excel terpisah**.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| I.1 | Tabel daya output per Pon Port (level OLT) | OLT bisa punya banyak jalur (Pon 1, Pon 2, dst), masing-masing dengan kekuatan sinyal awal (dBm) yang bisa diatur | 🟡 Menengah |
| I.2 | Perhitungan rugi sinyal Splitter Ratio (1:2 s/d 1:64) | Rumus otomatis menghitung penurunan sinyal berdasarkan rasio pembagi standar industri | 🔴 Kompleks |
| I.3 | Perhitungan rugi sinyal Splitter PLC/Tap (20:80 s/d 50:50) | Rumus otomatis untuk pembagi sinyal tidak simetris, dipakai saat sinyal perlu diteruskan ke titik/ODP berikutnya | 🔴 Kompleks |
| I.4 | Perhitungan berantai otomatis (cascading) | Setiap kali ada perubahan di satu titik (misal daya OLT diubah), **seluruh jaringan di bawahnya otomatis dihitung ulang** sampai ke titik pelanggan paling ujung | 🔴 Kompleks |
| I.5 | Tampilan hasil perhitungan real-time | Nilai "Input Laser", "Output Laser", dan sinyal untuk titik berikutnya ditampilkan langsung di diagram maupun form, tanpa perlu tombol hitung manual | 🟡 Menengah |

---

## J. Kualitas, Keamanan Data & Infrastruktur Pendukung

Pekerjaan di balik layar yang tidak terlihat langsung oleh pengguna, tapi penting untuk memastikan aplikasi stabil dan datanya aman.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| J.1 | Perbaikan bug kompatibilitas database | Ditemukan dan diperbaiki bug yang sempat menghambat seluruh proses pengujian otomatis aplikasi | 🟡 Menengah |
| J.2 | Integrasi Google Drive API | Menghubungkan aplikasi dengan Google Drive untuk penyimpanan file foto secara otomatis dan aman | 🔴 Kompleks |
| J.3 | Penulisan pengujian otomatis (automated testing) | **260 skenario pengujian** ditulis untuk memastikan setiap fitur berjalan benar dan mencegah kerusakan saat ada perubahan kode di kemudian hari (angka ini bertambah terus seiring modul baru ditambahkan) | 🔴 Kompleks |
| J.4 | Perbaikan bug redirect setelah login | Kadang setelah login berhasil, halaman tidak langsung berpindah dan harus di-refresh manual — akar masalahnya ditemukan (mekanisme keamanan bawaan sistem yang mendeteksi perubahan versi tampilan saat development) dan diperbaiki | 🟡 Menengah |

---

## K. Pencatatan Sambungan Client & Kabel Drop (di Menu Topologi)

Fitur tambahan pada setiap titik ODP untuk mencatat detail pemasangan kabel terakhir ke rumah pelanggan (drop cable), sekaligus menyambungkan hasilnya ke Kalkulator Daya Optik (Modul I) agar terlihat **daya sinyal riil yang sampai di rumah client**, bukan cuma sampai ODP.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| K.1 | Form sambungan client per titik ODP | Pencatatan nama & alamat client yang dipasang — dibuat fleksibel (bebas teks, tidak wajib terhubung ke data pelanggan resmi di sistem) | 🟡 Menengah |
| K.2 | Upload foto instalasi ke Google Drive | Foto bukti pemasangan per sambungan, tersimpan otomatis ke Google Drive (integrasi API pihak ketiga) | 🔴 Kompleks |
| K.3 | Pencatatan pemakaian kabel | Teknisi input kabel dibawa & kabel sisa (meter); kabel terpakai (dibawa − sisa) dihitung otomatis | 🟢 Sederhana |
| K.4 | Perhitungan otomatis redaman dari kabel terpakai | Panjang kabel terpakai dikonversi jadi tambahan rugi sinyal (dB), lalu dikurangkan dari hasil Kalkulator Daya Optik untuk menghasilkan angka **"Daya di Client"** — terhubung langsung dengan Modul I | 🔴 Kompleks |
| K.5 | Catatan sambungan/splice kabel | Field catatan bebas untuk mendokumentasikan jika ada sambungan tambahan di sepanjang jalur kabel | 🟢 Sederhana |
| K.6 | Titik koordinat rumah client | Input latitude/longitude rumah client, disiapkan untuk mode peta geografis di masa depan (tampilan pin di peta belum dibangun) | 🟢 Sederhana |

---

## L. Sales & Komisi (Hierarki Kepala/Referral)

Halaman untuk mengelola tim sales (kepala & referral) dan aturan komisi mereka — sebelumnya halaman ini masih kosong (placeholder), sekarang sudah berfungsi penuh dan siap dipakai.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| L.1 | Halaman kelola hierarki sales (kepala & referral) | Menampilkan semua sales, siapa atasannya (kepala), berapa referral & client yang ditangani; bisa diedit langsung | 🟡 Menengah |
| L.2 | Validasi hierarki 1 level | Sistem mencegah kesalahan struktur — sales yang sudah punya referral tidak bisa dijadikan referral orang lain, dan referral tidak bisa dijadikan atasan bagi sales lain (jaga supaya strukturnya tetap rapi, cuma kepala + 1 level referral) | 🟡 Menengah |
| L.3 | Halaman Aturan Komisi | Tiap sales bisa diset nominal komisi "Self" (saat dia sendiri closing client) dan "Referral" (saat anak buahnya closing client), masing-masing untuk komisi pertama gabung & komisi bulanan | 🟡 Menengah |
| L.4 | Halaman Riwayat Komisi | Menampilkan daftar komisi yang sudah tercatat per sales & client — sekarang sudah berisi data asli dan dilengkapi dashboard (lihat Modul O.11) | 🟢 Sederhana |
| L.5 | Sinkronisasi otomatis dengan data Pengguna | Profil sales otomatis tersambung saat sebuah akun diberi role "sales" di halaman Pengguna, tidak perlu input dobel | 🟢 Sederhana |
| L.6 | Kalkulator persentase di form Aturan Komisi | Admin bisa isi nominal komisi dengan dua cara: langsung angka Rupiah, atau persentase dari suatu basis (mis. harga paket) dengan hasil hitungan tampil langsung — apapun caranya, yang tersimpan di database tetap nominal Rupiah tetap | 🟡 Menengah |
| L.7 | Riwayat Komisi dibatasi per pemilik + gaya mutasi rekening | Sales (kepala maupun referral) sekarang cuma lihat komisi miliknya sendiri (sebelumnya semua sales bisa saling lihat punya orang lain — sudah diperbaiki). Tampilan diubah jadi dikelompokkan per bulan dengan subtotal lunas/pending, dan tiap komisi referral menyebutkan nama referral yang closing | 🟡 Menengah |

> **Catatan:** Komisi kini otomatis tercipta saat tagihan pertama client lunas (lihat Modul O.10) — modul ini menyiapkan "aturan main"-nya (struktur tim & besaran komisi) dan tempat riwayatnya muncul.

---

## M. Kontrol Akses per Role (Menu, Halaman & Data)

Sebelumnya, semua staf yang login (apapun jabatannya) melihat menu yang sama persis dan bisa mengakses/melihat semua data di sistem — tidak ada pembatasan. Modul ini menutup celah tersebut: setiap role (Admin, Sales, Teknisi, Collector) sekarang hanya melihat menu dan data yang relevan dengan pekerjaannya.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| M.1 | Sistem pembatas akses per halaman | Setiap halaman/aksi kini mengecek role staf yang login sebelum mengizinkan akses — dibangun custom (tanpa tambahan package/biaya lisensi), Admin otomatis bisa akses semua | 🟡 Menengah |
| M.2 | Menu sidebar otomatis menyesuaikan role | Sales tidak lagi melihat menu Teknisi/Billing, Teknisi tidak melihat menu Sales/Pengguna, dst — tampilan jadi lebih rapi dan tidak membingungkan staf | 🟡 Menengah |
| M.3 | Halaman "Tidak Punya Akses" (403) | Kalau staf coba buka alamat halaman yang bukan haknya secara langsung, muncul halaman penjelasan yang jelas (bukan error teknis membingungkan) | 🟢 Sederhana |
| M.4 | Data Client dibatasi per Sales pemilik | Sales cuma bisa melihat dan mengelola client yang menjadi tanggung jawabnya sendiri — client milik sales lain otomatis tersembunyi total, termasuk saat tambah client baru otomatis tercatat atas namanya sendiri | 🔴 Kompleks |
| M.5 | Data Work Order dibatasi per Teknisi yang ditugaskan | Teknisi cuma melihat & mengerjakan tugas (Work Order) yang di-assign ke dirinya; pembuatan & penghapusan tugas baru cuma bisa dilakukan Admin — sesuai alur kerja "Admin buat tugas → Teknisi kerjakan" | 🔴 Kompleks |
| M.6 | Jejak audit "Terakhir Diedit Oleh" di Topologi | Setiap OLT/ODC/ODP mencatat otomatis siapa staf yang terakhir mengubah datanya beserta waktunya, tanpa perlu diisi manual — berguna untuk pelacakan kalau ada perubahan yang perlu ditelusuri | 🟢 Sederhana |
| M.7 | Menu Billing dibatasi khusus Admin | Halaman Invoice & Pembayaran sebelumnya bisa diakses Collector, sekarang murni jadi alat kerja Admin (memantau tagihan & menugaskan penagihan) — Collector cuma melihat tugas penagihan yang sudah ditugaskan ke dirinya lewat menu Collector sendiri | 🟡 Menengah |

> **Catatan:** Beberapa item keamanan lain dari rencana awal (2FA khusus role tertentu, konfirmasi password untuk aksi sensitif) masih belum dikerjakan — lihat `todo.md` untuk daftar lengkapnya.

---

## N. Billing & Pembayaran Otomatis (Invoice, Payment Gateway, Komisi)

Modul inti yang sebelumnya belum dikerjakan sama sekali — sekarang tagihan bulanan terbit sendiri, bisa dibayar online maupun tunai, dan komisi sales tercatat otomatis tanpa campur tangan manual.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| N.1 | Generate invoice bulanan otomatis | Perintah terjadwal yang otomatis membuat tagihan tiap client aktif sesuai harga paketnya, aman dijalankan berulang kali tanpa membuat tagihan dobel | 🟡 Menengah |
| N.2 | Integrasi payment gateway (Midtrans) yang mudah diganti | Pembayaran online (Midtrans Snap) dibangun di belakang lapisan pemisah tersendiri — kalau nanti pindah provider pembayaran lain, cukup ganti 1 bagian kode saja tanpa bongkar fitur lain | 🔴 Kompleks |
| N.3 | Webhook otomatis update status pembayaran | Notifikasi dari Midtrans (berhasil/gagal/menunggu) diverifikasi keasliannya lalu otomatis memperbarui status tagihan, tanpa perlu dicek manual satu-satu | 🔴 Kompleks |
| N.4 | Pencatatan pembayaran tunai (cash) | Admin/kolektor bisa mencatat pembayaran tunai langsung dari halaman tagihan, otomatis mengubah status tagihan jadi lunas | 🟡 Menengah |
| N.5 | Komisi sales tercipta otomatis | Begitu ada client baru gabung atau tagihan lunas, komisi sales (dan komisi atasannya kalau sales itu seorang referral) otomatis tercatat sesuai aturan yang sudah diset — tidak perlu input manual lagi | 🔴 Kompleks |
| N.6 | Tanggal jatuh tempo tagihan per pelanggan | Tiap pelanggan bisa punya tanggal jatuh tempo sendiri-sendiri, bukan tanggal seragam untuk semua pelanggan | 🟢 Sederhana |
| N.7 | Reminder otomatis H-3 ke kolektor | Tagihan yang mendekati jatuh tempo (3 hari) atau sudah lewat otomatis muncul sebagai daftar "perlu ditagih", hilang sendiri begitu dibayar | 🟡 Menengah |
| N.8 | Sistem penugasan penagihan per tagihan | Admin bisa men-checklist beberapa tagihan sekaligus lalu menugaskannya ke staf tertentu (siapapun, lintas role) untuk ditagih — staf tersebut, begitu login, hanya melihat tugas penagihan miliknya sendiri | 🔴 Kompleks |

---

## O. Penyempurnaan Billing, Komisi & Client (Lanjutan)

Rangkaian penyempurnaan lanjutan atas modul Billing, Komisi, dan Client — hasil dari pemakaian riil yang memunculkan kebutuhan baru: cara bayar yang lebih fleksibel, mekanisme ganti paket yang aman terhadap histori lama, halaman kerja lebih ringkas buat staf sales di lapangan, serta dashboard komisi yang mudah dibaca orang awam.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| O.1 | Perbaikan & penyederhanaan form splitter di diagram Topologi | Perbaikan label "Rasio Splitter"/"Splitter PLC" yang sempat tertukar; field "Kapasitas Port" otomatis disembunyikan kalau rasio splitter sudah dipilih (rasio sudah menentukan jumlah port, tidak perlu diisi dobel) | 🟢 Sederhana |
| O.2 | ODC bertingkat (cascading) di diagram Topologi | ODC sekarang bisa dipasang bercabang dari ODC lain (tidak cuma langsung dari OLT), lengkap dengan Kalkulator Daya Optik yang otomatis hitung ulang jenjang di bawahnya | 🔴 Kompleks |
| O.3 | Kolom "Sales" di tabel Invoice, Pembayaran & Collector | Setiap baris tagihan/pembayaran kini menampilkan nama sales penanggung jawab client tersebut, tanpa perlu buka detail satu-satu | 🟢 Sederhana |
| O.4 | Pembayaran tagihan borongan/dimuka (beberapa bulan sekaligus) | Kolektor bisa mencatat satu pembayaran cash yang otomatis melunasi tunggakan lama dulu, baru sisanya dipakai membayar di muka untuk bulan-bulan berikutnya — jumlah bulan bebas, tagihan bulan depan dibuatkan otomatis saat dibutuhkan | 🔴 Kompleks |
| O.5 | Perbaikan status lunas untuk pembayaran sebagian | Sebelumnya, membayar dengan nominal kurang dari tagihan tetap langsung dianggap lunas penuh (bug) — sekarang status baru berubah jadi "Lunas" kalau totalnya benar-benar mencukupi, sisanya tercatat sebagai tunggakan | 🟡 Menengah |
| O.6 | Mekanisme ganti paket (upgrade/downgrade) tanpa mengubah histori tagihan lama | Admin bisa mengganti paket seorang client kapan saja — tagihan bulan-bulan sebelumnya tetap memakai harga paket lama, harga baru otomatis berlaku mulai periode tagihan berikutnya yang belum diterbitkan, plus tersimpan riwayat kapan & oleh siapa paket diganti | 🟡 Menengah |
| O.7 | Penghapusan (hapus) data client dinonaktifkan | Tombol maupun akses langsung untuk menghapus data client ditutup total (baik di tampilan maupun jalur backend-nya) — cara resmi "menghilangkan" client sekarang adalah mengubah statusnya jadi nonaktif, supaya histori tagihan/pembayaran client tidak pernah hilang tak sengaja | 🟢 Sederhana |
| O.8 | Halaman kelola client khusus staf sales (`/sales/clients`) | Selain halaman Client versi lengkap (kini murni untuk Admin), staf sales sekarang punya halaman kerja sendiri yang lebih ringkas — cuma field yang relevan buat sales (tanpa pengaturan teknis seperti IP router), plus otomatis hanya menampilkan client miliknya sendiri | 🟡 Menengah |
| O.9 | Upload foto client — banyak sekaligus & langsung dari kamera HP | Saat input/ubah data client dari HP, staf sales bisa langsung memotret pakai kamera atau memilih beberapa foto dari galeri dalam satu kali proses; setiap client bisa punya banyak foto, foto lama yang salah bisa dihapus satu-satu tanpa mengganggu yang lain | 🔴 Kompleks |
| O.10 | Komisi "First Join" jadi pasca-bayar | Sebelumnya komisi closing baru langsung tercatat begitu client didaftarkan; sekarang baru tercatat setelah client benar-benar membayar tagihan pertamanya (umumnya bulan berikutnya) — sejalan dengan prinsip "bayar dulu, komisi cair kemudian" | 🟡 Menengah |
| O.11 | Dashboard Komisi (ringkasan & grafik) | Halaman Riwayat Komisi diperkaya jadi dashboard: total komisi bulan ini, rata-rata komisi 6 bulan terakhir, estimasi "potensi" komisi kalau semua tagihan bulan ini lunas, grafik tren 6 bulan, papan peringkat sales bulan ini (khusus Admin), serta tombol "Tandai Dibayar" supaya status lunas/pending komisi bisa benar-benar dikelola | 🔴 Kompleks |
| O.12 | Menu Finance (kerangka awal) | Menu baru "Finance" beserta 2 sub-halaman (Dashboard & Operasional) disiapkan khusus Admin, sebagai kerangka untuk modul pencatatan keuangan perusahaan berikutnya | 🟢 Sederhana |

---

## P. Tim Sales Mandiri untuk Kepala Sales (Self-Service)

Sebelumnya, hanya Admin yang bisa menambahkan sales baru dan menyusun siapa atasan (kepala) dari seorang sales — kepala sales sendiri tidak punya alat kerja apapun untuk mengurus timnya. Modul ini memberi kepala sales halaman kerja sendiri untuk merekrut anak buah dan memantau hasil kerja mereka, tanpa harus minta bantuan Admin setiap kali.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| P.1 | Halaman baru "Tim Saya" khusus staf sales | Kepala sales bisa melihat daftar anak buahnya sendiri (nama, email, status, jumlah client yang ditangani) langsung dari menu Sales, tanpa perlu akses ke halaman Data Sales yang khusus Admin | 🟡 Menengah |
| P.2 | Kepala sales bisa menambahkan anak buah sendiri | Form "Tambah Anak Buah" langsung membuat akun login baru sekaligus profil sales-nya, otomatis tertaut sebagai anak buah dari kepala yang sedang login — tidak perlu lagi minta Admin buatkan akun lalu diatur atasannya secara terpisah | 🟡 Menengah |
| P.3 | Pembatasan: hanya kepala yang boleh merekrut | Sistem mencegah seorang sales yang berstatus "anak buah" (referral) menambahkan anak buahnya sendiri — sejalan dengan aturan hierarki 1 level yang sudah ada (Modul L.2), supaya struktur tim tetap rapi | 🟢 Sederhana |
| P.4 | Riwayat Komisi kepala kini menyertakan komisi anak buah | Sebelumnya kepala hanya melihat komisi miliknya sendiri (termasuk bonus dari referral) — sekarang kepala juga bisa melihat komisi "self" milik tiap anak buahnya (dari client yang mereka tangani sendiri), sehingga kinerja tim terlihat utuh dalam satu halaman | 🟡 Menengah |
| P.5 | Ringkasan "Komisi per Anak Buah" di dashboard | Kartu ringkasan baru menampilkan total komisi tiap anak buah (sepanjang waktu), memudahkan kepala membandingkan performa antar anggota timnya tanpa harus menyaring data satu-satu | 🟡 Menengah |
| P.6 | Label kepemilikan pada tiap baris riwayat komisi | Baris komisi kini menyebutkan nama sales pemiliknya kapan pun itu bukan milik orang yang sedang melihat (berlaku juga untuk tampilan Admin) — menghindari salah tafsir saat melihat gabungan komisi tim | 🟢 Sederhana |

> **Catatan:** Seluruh alur di atas (rekrut anak buah, larangan rekrut oleh non-kepala, visibilitas komisi tim) sudah dilengkapi pengujian otomatis tersendiri, menambah cakupan pada Modul J.3.

---

## Q. Penyambungan Client ke Port ODP & Penyempurnaan Diagram Topologi (Lanjutan)

Sebelumnya, sambungan client ke sebuah ODP hanya tercatat sebagai satu baris relasi biasa (client terhubung ke ODP mana), tanpa tahu **port berapa** yang sebenarnya dipakai atau **berapa meter kabel** yang ditarik ke sana — padahal ODP fisik punya jumlah port terbatas sesuai rasio splitter-nya. Modul ini menyambungkan data client dengan sistem pencatatan port & kabel yang sudah ada (Modul K), lalu memvisualisasikannya di diagram Topologi (Modul H) supaya admin/teknisi bisa langsung melihat ODP mana yang portnya sudah penuh dan kapan perlu pasang ODP baru — sekaligus beberapa perbaikan & penyederhanaan hasil pemakaian riil.

| No | Kegiatan | Detail | Kompleksitas |
|---|---|---|---|
| Q.1 | Client kini otomatis tampil sebagai node baru di diagram Topologi | Begitu seorang client terhubung ke suatu ODP, otomatis muncul sebagai kotak endpoint baru (warna biru khusus, beda dari OLT/ODC/ODP) tersambung garis ke ODP tersebut — isinya nama, paket, dan IP router client, tanpa perlu digambar manual | 🔴 Kompleks |
| Q.2 | Pemilihan Port ODP & pencatatan panjang kabel langsung di form Client | Form tambah/ubah client (halaman `/clients`) kini punya pilihan "Port ODP" yang otomatis hanya menampilkan port yang masih kosong sesuai kapasitas ODP terpilih, plus field "Panjang Kabel (meter)" — begitu disimpan, otomatis tersambung ke sistem pencatatan port (Modul K) dan ikut dihitung ulang oleh Kalkulator Daya Optik (Modul I) | 🔴 Kompleks |
| Q.3 | Validasi port ODP: tidak bisa dobel pakai atau melebihi kapasitas | Sistem otomatis menolak kalau port yang dipilih sudah dipakai client lain di ODP yang sama, atau nomor port melebihi kapasitas fisik ODP tersebut — berlaku baik saat diisi dari form Client maupun dari Work Order | 🟡 Menengah |
| Q.4 | Pencatatan port & panjang kabel juga tersedia dari laporan Work Order | Selain lewat form Client, teknisi bisa mengisi port & panjang kabel langsung dari laporan Work Order saat pemasangan/maintenance — datanya otomatis tersinkron ke sistem pencatatan port yang sama, tidak perlu berpindah ke menu Topologi | 🟡 Menengah |
| Q.5 | Informasi port & panjang kabel ditampilkan di halaman Data Client | Detail client kini menampilkan port ODP dan panjang kabel yang terpasang, memudahkan admin/teknisi kalau sewaktu-waktu perlu maintenance ulang tanpa harus membuka menu Topologi dulu | 🟢 Sederhana |
| Q.6 | Kapasitas port ODP/ODC otomatis ikut rasio splitter | Field "Kapasitas Port" yang tadinya diisi manual di form ODC/ODP dihapus — jumlah port sekarang otomatis mengikuti rasio splitter yang dipilih (misal splitter 1:8 = otomatis 8 port), mengurangi risiko salah input yang bisa membuat perhitungan daya optik jadi keliru | 🟢 Sederhana |
| Q.7 | Perbaikan bug geser (drag & drop) pada node client di diagram Topologi | Node client yang baru ditambahkan (Q.1) sempat tidak bisa digeser dan garis sambungannya melompat ke pojok kiri atas — akar masalah ditemukan (kesalahan logika pengecekan posisi tersimpan) dan diperbaiki | 🟡 Menengah |
| Q.8 | ID Pelanggan disederhanakan memakai ID sistem | Kode pelanggan custom (misalnya "P0001") yang dulu diinput manual sekarang digantikan otomatis oleh ID unik yang sistem sendiri buat — mengurangi risiko duplikat/salah input dan menyederhanakan seluruh form & tampilan terkait di aplikasi | 🟢 Sederhana |
| Q.9 | Form Client dikelompokkan jadi 3 bagian biar lebih mudah diisi | Form tambah/ubah client yang sebelumnya satu susunan panjang, sekarang dikelompokkan jadi 3 bagian dengan judul jelas: "Informasi Pelanggan", "Jaringan", dan "Alamat" | 🟢 Sederhana |
| Q.10 | Update data referensi pelanggan dari rekap terbaru | Data awal pelanggan (Modul A) diperbarui memakai rekap terbaru, termasuk penyesuaian otomatis terhadap perbedaan format kolom pada file sumber yang baru | 🟢 Sederhana |

> **Catatan:** Modul ini melengkapi Modul H (Diagram Topologi), I (Kalkulator Daya Optik), dan K (Pencatatan Sambungan Client & Kabel Drop) — sebelumnya ketiganya hanya bisa diisi lewat menu Topologi sendiri; sekarang datanya juga bisa masuk dari form Client maupun Work Order, tapi tetap bermuara ke satu sistem pencatatan yang sama sehingga tidak ada data ganda.
