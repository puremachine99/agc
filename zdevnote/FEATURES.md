# Daftar Fitur — ISP RT/RW Net

Dokumen tunggal untuk status fitur aplikasi: yang sudah jalan, keputusan teknis, dan yang belum dikerjakan. Log harian ada di `tasks.md`, rincian harga di `PRICING.md`, laporan untuk klien di `report.md`.

## 🌐 Publik & Portal Pelanggan

- **Landing page** (`/`): hero, keunggulan, daftar paket aktif (urut harga), CTA
- **Login pelanggan** (`/login`) pakai no. HP + password, sesi terpisah dari staf, dibatasi 5 percobaan/menit
- **Dashboard pelanggan**: tagihan berjalan + riwayat pembayaran
- **Bayar tagihan online** lewat Midtrans Snap, status lunas otomatis dari webhook
- **Keluhan** (`/keluhan`): lapor gangguan dan pantau status penanganannya
- **Pengaturan WiFi**: tombol ganti SSID & password (membuka halaman modem lewat `router_ip`)
- **Profil pelanggan** dan ganti password

## 👤 Admin Panel (`/adminstb`)

### Dashboard

- Interaktif: KPI dengan perbandingan bulan lalu (bisa diklik), grafik dengan tooltip & toggle 6/12 bulan, progres penagihan, daftar "Perlu Perhatian" (tunggakan & komplain), aksi cepat, refresh otomatis tiap menit
- Tombol ganti tema (terang / gelap / ikuti sistem) di header admin, portal pelanggan, dan landing page
- Ringkasan sesuai role: admin (client aktif, pemasukan, tagihan lunas/belum, lewat jatuh tempo, komplain & WO aktif, tren pemasukan 6 bulan), sales (client, revenue, komisi, setoran), teknisi (WO pending/dikerjakan/selesai + jadwal terdekat), collector (perlu ditagih, setoran tunai)

### Panduan

- Halaman Panduan (`/adminstb/panduan`): cara pakai tiap halaman, dengan pencarian; admin melihat semua panduan, role lain hanya panduan umum + role-nya

### Akun & Hak Akses

- Login staf pakai email **atau** no. HP; registrasi publik dimatikan (akun dibuat admin); verifikasi email aktif
- Manajemen user multi-role: satu akun bisa punya beberapa role sekaligus (admin, sales, teknisi, collector)
- Pembatasan akses per role di setiap halaman/aksi (admin selalu bisa semua) + halaman 403 yang jelas
- Menu sidebar otomatis menyesuaikan role, dikelompokkan (Menu, Keuangan, Tim, Master Data, Developer) tanpa menu dobel per role
- Data dibatasi per pemilik: sales hanya melihat client-nya, teknisi hanya work order-nya, kolektor hanya tagihan di list-nya
- Settings: profil, password, 2FA, passkey, tema tampilan
- 2FA wajib per role, diaktifkan lewat `REQUIRE_2FA_ROLES` di `.env` (mis. `admin,collector`; kosong = mati)
- Konfirmasi password untuk aksi sensitif: ubah aturan komisi dan ganti paket pelanggan
- Notifikasi in-app (lonceng): WO ditugaskan, komisi dibayar, komplain baru, ringkasan tagihan jatuh tempo; tandai dibaca / baca semua

### Pelanggan & Paket

- CRUD pelanggan: alamat bertingkat (provinsi/kota/kecamatan/desa, default Jawa Timur – Kab. Blitar), titik peta, ODP + port ODP + panjang kabel, IP router, SN modem, tanggal jatuh tempo, kolektor
- Status pelanggan **Menunggu Pasang**: client baru dari sales belum ditagih; otomatis **Aktif** saat WO PSB ditandai Selesai
- ID pelanggan memakai ID sistem; data pelanggan tidak bisa dihapus (cukup dinonaktifkan) agar histori tagihan aman
- Tempel link share-location WhatsApp/Google Maps → koordinat & pin otomatis
- Foto pelanggan lebih dari satu, langsung dari kamera HP atau galeri (Google Drive)
- Paket internet: admin bisa CRUD, sales hanya melihat
- Ganti paket (upgrade/downgrade) tanpa mengubah tagihan lama, riwayat perubahan tersimpan
- Riwayat aktivitas pelanggan: tagihan, pembayaran, dan work order digabung dalam satu timeline di detail client
- Import data awal (paket, pelanggan, riwayat pembayaran) dari CSV/Excel + perintah `db:dump-seeder`

### Billing & Penagihan

- Generate invoice otomatis setiap tanggal 1 pukul 01:00 (`billing:generate-invoices`, aman dijalankan ulang)
- Pengingat harian pukul 08:00 ke kolektor untuk tagihan jatuh tempo ≤ 3 hari / lewat (`billing:notify-due-invoices`)
- Daftar invoice (filter status/periode/sales/kolektor, multi-select Shift/Ctrl) dan daftar pembayaran
- Bayar tunai: lunasi tunggakan + bayar beberapa bulan di muka sekaligus; pembayaran sebagian tercatat sebagai tunggakan
- Payment gateway Midtrans di balik lapisan yang bisa diganti provider lain (tanpa SDK)
- **List Penagihan**: kelompokkan pelanggan per kolektor (semua client satu sales atau pilih manual)
- Halaman tugas kolektor (**Tagih Pelanggan**): tab "Perlu Ditagih" dan "Lunas Bulan Ini" (checklist), kolom & filter per desa (untuk rute), tombol "Semua belum lunas" (tidak hanya jatuh tempo ≤3 hari), statistik setoran & estimasi komisi
- Tombol **Terima Bayaran** (bayar tunai) + link **Kirim bukti via WA** untuk tiap pembayaran
- **Rekap & Setoran** per kolektor per periode: jumlah tagihan, lunas/belum, % tertagih, uang tunai diterima
- **Kontrol setoran tunai**: daftar uang cash yang belum disetor per kolektor (semua periode); admin menekan **Terima Setoran** → tercatat siapa yang menerima & kapan (ditolak bila jumlahnya berubah)

### Sales & Komisi

- Data sales dengan hierarki kepala → referral (1 level, tervalidasi); profil sales otomatis dari akun ber-role sales
- Kepala sales bisa merekrut anak buah sendiri (Tim Saya)
- Input pelanggan oleh sales dengan form ringkas + upload foto
- Aturan komisi per sales (self & referral, first join & bulanan), bisa diisi nominal atau persentase
- Komisi otomatis: first join (pasca-bayar, saat tagihan pertama lunas) dan bulanan (setiap invoice lunas), termasuk komisi atasan
- Dashboard komisi: total bulan ini, rata-rata 6 bulan, potensi, tren, leaderboard (admin), komisi tim (kepala), setoran bulan ini (sales)
- Admin menandai komisi sudah dibayar → sales dapat notifikasi
- Penjelasan di layar: komisi baru tercatat setelah tagihan lunas penuh
- Laporan performa seluruh sales (admin): komisi, revenue, setoran, tren bulanan/harian

### Teknisi

- Data teknisi: daftar teknisi beserta beban work order (pending/dikerjakan/selesai); admin bisa mengubah jenis (maintenance/PSB)
- Work order: admin membuat/menghapus, teknisi meng-update; jalur OLT/ODC/ODP, port & kabel, redaman, IP router, SN modem, foto ke Google Drive
- Biaya WO otomatis: PSB = Rp100.000 + Rp400.000/km kabel; maintenance = jumlah item biaya yang diisi teknisi
- Data teknis otomatis tersalin ke pelanggan saat WO selesai (ODP, IP router, SN modem)
- Halaman **Lengkapi Data Jaringan**: teknisi melengkapi ODP & IP router tanpa lewat WO
- WO PSB yang selesai otomatis mengaktifkan client (mulai ditagih)

### Developer Mode (khusus admin)

- **Error Log**: baca file `storage/logs`, filter file & level, pencarian, kosongkan log (konfirmasi password)
- Detail error: exception + penyebab, konteks request (URL, method, route, IP, user, nama field input), stack trace (frame vendor bisa disembunyikan), cuplikan source code di baris error
- Tombol **Copy Detail** (ringkasan rapi) & **Copy Raw**
- **User Impersonation**: login sebagai user non-admin (konfirmasi password), banner "Kembali ke Admin", tercatat di log

### Finance

- **Dashboard**: grafik pemasukan vs pengeluaran berdampingan (klik batang → pengeluaran bulan itu), perbandingan dengan tahun lalu, margin, bulan terbaik, laba bersih, piutang, pemasukan per metode bayar, pengeluaran per kategori
- **Operasional**: catat pengeluaran (tanggal, kategori, nominal, keterangan, bukti foto opsional) dengan filter per bulan

### Jaringan FTTH

- Manajemen OLT + PON port (daya awal per port), ODC bertingkat, ODP beserta port-nya; kapasitas port mengikuti rasio splitter
- Kalkulator daya optik: rugi splitter ratio & PLC/tap, dihitung berantai otomatis sampai "daya di client" (termasuk redaman kabel drop)
- Pencatatan sambungan client & kabel drop per port ODP (kabel dibawa/sisa, catatan splice, foto)
- **Diagram topologi** interaktif: node OLT/ODC/ODP/client, drag & drop tersimpan, grid + snap, zoom, pan, multi-select, fullscreen, CRUD lewat klik kanan, panel detail (route `topology`; URL lama `topology-test` redirect ke sini)
- Peta topologi geografis (Leaflet)
- Catatan teknis & jejak "terakhir diedit oleh" di setiap OLT/ODC/ODP

## 🧭 Keputusan Teknis

- Role memakai kolom `roles` (JSON) + middleware `EnsureUserHasRole` custom, **bukan** `spatie/laravel-permission`
- Midtrans dipanggil langsung lewat HTTP client di `MidtransGateway`, **tanpa** SDK `midtrans/midtrans-php`; kolom tagihan generik (`gateway_*`)
- `laravel/sanctum` tidak dipasang (belum ada API publik)
- Pelanggan (`Client`) adalah model login terpisah (guard `client`), bukan role user
- Queue memakai driver `database`

## 🚧 Belum Dikerjakan

**Fitur**
- [ ] GCP setting untuk tambah client (ditunda)
- [ ] Notifikasi lewat WhatsApp / push (saat ini hanya lonceng di app)
- [ ] Draf / mode offline untuk form tambah client & WO saat sinyal jelek
- [ ] Rute tagih harian (urut desa/jarak, buka Google Maps)
- [ ] Alur isolir pelanggan yang menunggak

**Deployment & Operasional**
- [ ] `php artisan migrate` di server untuk tabel `expenses`, status `pending_installation` client, dan kolom setoran (`payments.deposited_at`)
- [ ] Isi `REQUIRE_2FA_ROLES=admin,collector` di `.env` production setelah semua admin & collector mengaktifkan 2FA
- [ ] Setup VPS, domain, SSL
- [ ] Supervisor (queue worker) di lokal dan production
- [ ] Backup database otomatis harian
- [ ] Akun Midtrans production (verifikasi bisnis)
- [ ] Staging environment untuk uji generator tagihan sebelum ke data asli
- [ ] Monitoring error (Sentry/Telescope)
- [ ] Dokumentasi SOP internal (input client baru, isi work order, dll.)

## 🧾 Penagihan

Seluruh fitur yang sudah jalan tercantum di `PRICING.md`: Modul A–Q ditagih (harga akhir Rp 24.444.000), Modul R–Z diberikan gratis (bagian 5).

`PRICING_v2.md` (versi pembanding): Modul A–Q ditagih (harga akhir tetap Rp 24.444.000); Modul R–AF dicantumkan dengan nilai yang dicoret sebagai diskon 100% dan tidak masuk total.
