# Task 2026-08-05

## 1. Laporan — `/adminstb/reports`
- [x] Halaman Laporan Performa Sales khusus admin. *(tabel seluruh sales: jumlah client, komisi periode, total komisi, lunas/menunggu, revenue, setoran)*
- [x] Filter tahun & bulan — tren otomatis bulanan (setahun) atau harian (sebulan).
- [x] Grafik tren komisi & tren revenue, plus ringkasan sales aktif, total komisi, potensi bulan ini, komisi menunggu dibayar.
- [x] Non-admin tetap melihat halaman placeholder.

# Task 2026-08-08

## 1. Notifikasi In-App
- [x] Tabel `notifications` + data notifikasi (jumlah belum dibaca & 10 terbaru) dibagikan ke semua halaman staf.
- [x] Ikon lonceng di header: badge jumlah belum dibaca, daftar notifikasi, klik langsung ke halaman terkait.
- [x] Tandai dibaca per notifikasi (hanya milik sendiri) + tandai semua sudah dibaca.
- [x] Notifikasi ke teknisi saat ditugaskan Work Order.
- [x] Notifikasi ke sales saat komisinya ditandai dibayar.
- [x] Notifikasi ke seluruh admin saat ada komplain baru.
- [x] Perintah `billing:notify-due-invoices` — ringkasan harian tagihan jatuh tempo ke tiap kolektor, terjadwal pukul 08:00.

# Task 2026-08-13

## 1. Billing Invoices — `/billing/invoices`
- [x] Multi-select row pakai shift+ctrl+click untuk bulk action (mis. print, tandai lunas, export, dll).
- [x] Bikin fitur **list client penagihan**:
  - Admin bikin beberapa "list" berisi client (CRUD): isi bisa all client dari 1 sales, atau pilih manual satu-satu.
  - List tersebut di-assign ke collector. Collector tinggal kerja dari list yang sudah di-assign, gak perlu select ulang tiap bulan.
  - Hapus method assign per-client lama (assign ke sales/collector satu-satu) — diganti flow list/profiling ini.
  - Admin tinggal edit/add data client di dalam list tsb.
- [x] Lengkapi filter-filter yang masih belum ada di halaman ini (perlu diidentifikasi filter apa saja yang kurang). *(ditambah filter Status, Periode, Sales, dan Kolektor di atas tabel/grid invoice, plus tombol Reset Filter)*

## 2. Client Detail — `/clients`
- [x] Tambah info pembayaran + kolom collector. *(info pembayaran per-invoice sudah ada sebelumnya + sekarang tampilkan nama kolektor yg proses; kolom "Kolektor" ditambah di tabel/grid list & baris "Kolektor" di dialog detail)*
- [x] Tambah info port (mirip kolom collector) di halaman detail client. *(baris "Port ODP" di detail diperkaya: redaman/power akhir, + baris "Catatan Sambungan" kalau ada)*

## 3. Topology — `/network/topology-test`
- [x] Nama port otomatis terisi dari nama client, tapi tetap bisa diedit manual. *(auto-fill terjadi begitu client di-link ke port — dari /clients atau saat WO teknisi selesai — hanya kalau label masih kosong; kalau sudah diisi manual di halaman topologi, gak akan ketimpa lagi)*

## 4. Sales Clients — `/sales/clients`
- [x] Tambah input "share location" WhatsApp di form add/edit client — user paste link share-location dari WhatsApp di situ. *(input paste + tombol "Terapkan" di atas peta; otomatis parse lat/long dari link WA/Google Maps dan pindahin pin-nya. Link singkat goo.gl gak bisa diparse di browser, munculin pesan minta link lengkap)*

## 5. GCP Setting — Add Client
- [ ] Deferred, belum prioritas sekarang.

## 6. Role Permissions
- [x] Hapus menu Complain + Laporan untuk role selain admin. *(menu di sidebar sekarang admin-only; halaman/route-nya sendiri gak diubah — Laporan sudah lama nunjukin placeholder ke non-admin, Komplain masih read-only-accessible kalau diakses via URL langsung)*
- [x] Hapus menu2 yang muncul di role lain, tapi di admin gak berguna, contoh: /sales/clients. *(disembunyikan dari admin: Sales → Client Saya & Tim Saya (keduanya ternyata 403 kalau admin buka — controllernya emang scoped ke profil sales sendiri yang admin gak punya), Client → Client Saya (duplikat), Teknisi → Data Client (Teknis) (versi simplified dari Data Client admin). "Aturan Komisi"/"Riwayat Komisi" dicek dulu — itu beneran berguna buat admin (nunjukin data semua sales), jadi gak disembunyikan)*

# Task 2026-08-18

## 1. Topologi — `/network/topology-test`
- [x] Background grid kotak-kotak (mirip draw.io) di kanvas diagram.
- [x] Node otomatis nempel ke grid (snap to grid) tiap digeser.
- [x] Tinggi kanvas ngikutin sisa tinggi layar, gak lagi terpotong maksimal 70%.
- [x] Diagram otomatis di-tengahkan begitu halaman pertama dibuka.
- [x] Kontrol zoom: tombol zoom in/out di pojok kanvas, plus Ctrl/Cmd+scroll dari posisi kursor.
- [x] Panning ala Figma: klik-tahan-geser di area kosong, scrollbar dihilangkan, scroll/trackpad biasa ikut menggeser tampilan.
- [x] Multi-select node: Shift/Ctrl+klik atau Shift/Ctrl+drag (rubber-band), node terpilih digeser bareng.
- [x] Posisi node client (kotak biru) tersimpan permanen ke database. *(kolom `diagram_x`/`diagram_y` di tabel clients + endpoint penyimpanannya)*

## 2. SN Modem — Work Order, Data Client & Topologi
- [x] Field "SN Modem" di form Work Order (`/teknisi/work-orders`), sejajar dengan IP Router.
- [x] Kolom & field "SN Modem" di Data Client (`/clients`) — form, tabel, grid, dan dialog detail.
- [x] SN Modem otomatis tersalin dari Work Order ke data client saat WO "Selesai" (pola sama dengan IP Router, Modul F.5).
- [x] SN Modem tampil di panel detail node client pada diagram Topologi.

# Task 2026-08-24

## 1. Riwayat Komisi — `/sales/commissions`
- [x] Kartu ringkasan bulan ini untuk sales: revenue, komisi, dan setoran miliknya sendiri. *(admin tidak melihat kartu ini — admin tetap dapat leaderboard)*
- [x] Kepala sales melihat komisi "self" milik tiap anak buahnya + ringkasan komisi per anak buah.
- [x] Komisi referral menyebutkan nama anak buah yang closing client tersebut.
- [x] Test tambahan untuk visibilitas komisi kepala vs referral.

# Task 2026-08-29

## 1. Landing Page — `/`
- [x] Halaman publik: navbar, hero, keunggulan layanan, daftar paket aktif (langsung dari database, urut harga), CTA, footer.
- [x] Paket nonaktif tidak ikut tampil.

## 2. Portal Pelanggan
- [x] Login pelanggan pakai no. HP + password (`/login`), guard `client` terpisah dari staf, dibatasi 5 percobaan/menit.
- [x] Login staf dipindah ke bawah prefix `/adminstb`; logout pelanggan tidak ikut mengeluarkan sesi admin.
- [x] Dashboard pelanggan (`/dashboard`): tagihan berjalan + riwayat pembayaran.
- [x] Tombol "Bayar Sekarang" — Midtrans Snap, hanya untuk tagihan milik sendiri.
- [x] Halaman profil (`/profil`) + ganti password (wajib isi password lama).
- [x] Layout portal (header Profil/Keluar, link kembali ke beranda).

# Task 2026-10-29

## 1. Komplain / Keluhan
- [x] Halaman "Keluhan" di portal pelanggan (`/keluhan`): form buat keluhan + riwayat & status keluhan sendiri.
- [x] Menu "Keluhan" di header portal.
- [x] Admin bisa "Catat Komplain" atas nama pelanggan (laporan via telepon/WA).
- [x] Admin bisa ubah status komplain langsung dari tabel/grid (Baru → Diproses → Selesai); role lain tetap read-only.
- [x] Keluhan baru (dari portal maupun admin) otomatis memicu notifikasi ke semua admin.

## 2. Data Teknisi — `/adminstb/teknisi`
- [x] Ganti placeholder jadi daftar teknisi + beban work order (pending / dikerjakan / selesai).
- [x] Admin bisa ubah jenis teknisi (maintenance / PSB).
- [x] Teknisi baru tetap ditambahkan lewat Manajemen User (role teknisi) — tidak ada form dobel.
- [x] Relasi `workOrders` di model Teknisi.

## 3. Rekap Tagihan Kolektor — `/adminstb/collector/recap`
- [x] Ganti placeholder jadi rekap per kolektor per periode (filter tahun & bulan, default bulan berjalan).
- [x] Kolom: jumlah tagihan, lunas, belum lunas, % tertagih, setoran tunai bulan itu.
- [x] Client yang belum masuk list penagihan dikumpulkan di baris "Belum ditugaskan" (khusus admin).
- [x] Kolektor hanya melihat barisnya sendiri.

## 4. Finance
- [x] Tabel baru `expenses` (tanggal, kategori, nominal, keterangan, bukti, dicatat oleh) + model & factory.
- [x] Halaman Operasional: catat/ubah/hapus pengeluaran, filter per bulan, ringkasan per kategori.
- [x] Upload bukti/nota pengeluaran ke Google Drive (opsional), bisa dihapus saat edit.
- [x] Dashboard Finance: pemasukan vs pengeluaran per bulan, laba bersih, piutang, rincian per metode bayar & kategori, filter tahun.
- [ ] Jalankan `php artisan migrate` di server untuk tabel `expenses`.

## 5. QA
- [x] Test baru: komplain (admin & portal), data teknisi, rekap kolektor, finance (operasional & dashboard). *(total 363 test, semua lolos)*
- [x] Build frontend, type-check (`vue-tsc`), dan lint bersih.

## 6. Sisa To-Do yang Diselesaikan
- [x] Dashboard admin per role (admin, sales, teknisi, collector) — ganti placeholder.
- [x] Riwayat aktivitas pelanggan: tagihan + pembayaran + work order dalam satu timeline di detail client.
- [x] Tombol "Ganti SSID & Password" di portal pelanggan (link ke `router_ip`).
- [x] Halaman kolektor: tab "Lunas Bulan Ini" sebagai checklist, baris tidak lagi hilang begitu dibayar.
- [x] Biaya WO otomatis: PSB Rp100.000 + Rp400.000/km kabel, maintenance dari daftar item (tabel `work_order_items` kini dipakai).
- [x] 2FA wajib per role lewat `REQUIRE_2FA_ROLES` (default mati).
- [x] Konfirmasi password untuk ubah aturan komisi & ganti paket pelanggan.
- [x] Test baru untuk semua di atas *(total 383 test, semua lolos)*.
- [x] Tombol ganti tema (terang/gelap/sistem) di header admin, portal, dan landing.
- [x] Dashboard utama & Finance dibuat interaktif: KPI + perbandingan, chart dengan gridline/tooltip/keyboard, toggle 6/12 bulan, progres penagihan, daftar Perlu Perhatian, refresh otomatis.
- [x] Halaman Panduan (`/adminstb/panduan`) — tutorial tiap halaman, tampil sesuai role (admin melihat semua), dengan pencarian. *(total 385 test)*

## 7. Dokumentasi & Invoice
- [x] `FEATURES.md` — daftar fitur lengkap + status penagihan.
- [x] `PRICING.md` — tambah bagian 5: pekerjaan Modul R–Z sebagai bonus gratis (harga akhir tetap Rp 24.444.000).
- [x] Update task log yang tertinggal (5 Agustus – 29 Oktober).

# Task 2026-11-04

## 1. Developer Mode — `/adminstb/developer` (khusus admin)
- [x] Error Log: daftar file log, filter level, pencarian, kosongkan log (konfirmasi password).
- [x] Detail error: exception + penyebab, konteks request, stack trace (sembunyikan vendor), cuplikan source code (hanya file `.php` di dalam project).
- [x] Tombol Copy Detail & Copy Raw.
- [x] Konteks request (URL, method, route, IP, user agent, nama field input) otomatis di setiap error yang dicatat.
- [x] User Impersonation: login sebagai user non-admin, banner "Kembali ke Admin", jejak di log; admin tidak bisa di-impersonate.

## 2. Sidebar per Role
- [x] Menu dikelompokkan (Menu, Keuangan, Tim, Master Data, Developer); tiap halaman muncul sekali per role; grup kosong disembunyikan.
- [x] Label lebih jelas: Tagih Pelanggan, Rekap & Setoran, Work Order (Tugas), Daftar Teknisi, Lengkapi Data Jaringan, Terima Bayaran.

## 3. Perbaikan SSR
- [x] Halaman dengan peta (mis. `/adminstb/sales/clients`) crash di SSR (`window is not defined`) — Leaflet kini dimuat hanya di browser.

## 4. Hasil Evaluasi Lapangan (Council: sales / collector / teknisi)
- [x] Status client **Menunggu Pasang**: client dari sales tidak ditagih sebelum dipasang; otomatis Aktif saat WO PSB Selesai.
- [x] Halaman collector: kolom & filter desa, tombol "Semua belum lunas" (tidak hanya jatuh tempo ≤3 hari).
- [x] Penjelasan di layar: komisi tercatat setelah lunas penuh, client mulai ditagih setelah pemasangan, alur WO PSB.
- [x] Kontrol setoran tunai: uang belum disetor per collector + tombol Terima Setoran (tercatat siapa & kapan, ditolak bila jumlah berubah).
- [x] Link "Kirim bukti via WA" di riwayat pembayaran.
- [ ] Jalankan `php artisan migrate` di server (status client & kolom setoran).
- [ ] Client sales lama yang belum dipasang masih berstatus Aktif — ubah manual ke "Menunggu Pasang" bila perlu.
- [ ] Uji lapangan: ikut 1 orang per role setengah hari, catat titik mereka berpindah ke WA.

## 5. Dokumentasi & Invoice
- [x] `PRICING_v2.md`: Modul R–Z + modul baru AA–AF dicantumkan dengan nilai dicoret (diskon 100%), harga akhir tetap Rp 24.444.000.
- [x] `FEATURES.md`, `revisi.md` diperbarui.
