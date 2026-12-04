# Revisi Aplikasi RT/RW Net

Format: **Todo** singkat → **Solusi** → **File terdampak**.
Catatan: bagian "kemungkinan penyebab" perlu dikonfirmasi saat debugging (belum direproduksi).

Status: ✅ selesai · 🟡 sebagian (perlu konfirmasi/tes manual) · ⬜ belum

---

## A. Bug / Tidak Berfungsi

### ✅ 1. Ada perubahan harus refresh
- **Penyebab asli:** aplikasi diakses lewat tunnel HTTPS, tapi Laravel tidak mempercayai header proxy → setiap redirect setelah simpan mengarah ke `http://…`, dan browser memblokirnya (mixed content). Data sebenarnya tersimpan, tapi layar tidak berubah sampai di-refresh. Diperbaiki dengan `trustProxies` di `bootstrap/app.php` (test ditambahkan).
- **Real-time:** semua halaman admin sekarang memuat ulang datanya otomatis tiap ±10 detik (form yang sedang diisi tidak terganggu; halaman Topologi dikecualikan supaya node yang sedang digeser tidak loncat).
- **Solusi:** Cek flash/redirect Inertia setelah simpan; pastikan `to_route()` + `preserveState`/`router.reload({ only })` dipakai. Untuk data yang berubah dari user lain, tambahkan polling (`usePoll`) pada halaman dashboard/WO/topologi. Cek juga cache build (`npm run build`).
- **File:** `resources/js/pages/**/*.vue` (form submit & `onSuccess`), `app/Http/Middleware/HandleInertiaRequests.php`

### ✅ 2. Aturan komisi: input password tapi tidak terjadi apa-apa
- **Penyebab asli (dari log):** konfirmasi password Fortify mencari kolom `users.login` (username Fortify = `login`, kolom virtual email/HP) → error SQL `Unknown column 'login'`. Diperbaiki dengan `Fortify::confirmPasswordsUsing` (cek hash password langsung). Test ditambahkan.
- **Kemungkinan penyebab:** `handleConfirmed` menjalankan `openEdit(sale)` tetapi dialog edit tidak terbuka (dialog konfirmasi menutup lebih dulu / state bentrok); route `upsert` juga dilindungi `password.confirm`.
- **Solusi:** Buka dialog edit setelah dialog konfirmasi benar-benar tertutup (`nextTick`), tampilkan error bila konfirmasi gagal, uji alur end-to-end.
- **File:** `resources/js/pages/sales/CommissionRules.vue`, `resources/js/composables/usePasswordConfirmation.ts`, `resources/js/components/ConfirmPasswordDialog.vue`, `routes/web.php`

### ✅ 3. Tambah client belum bisa tersimpan
- **Penyebab asli:** sama dengan #1 (redirect `http://` diblokir lewat tunnel) — pesan sukses maupun pesan error validasi tidak pernah sampai ke layar. Sudah diperbaiki.
- **Dikerjakan:** tidak ada error server di log, jadi kemungkinan besar gagal validasi yang pesannya tidak tampil (mis. error foto `fotos.0` di form sales). Sekarang setiap gagal simpan memunculkan toast "Gagal menyimpan: …" (validasi, file terlalu besar, error server), dan error per-foto tampil di form sales. Perlu dicoba ulang untuk melihat pesan penyebabnya.
- **Kemungkinan penyebab:** validasi gagal tanpa pesan terlihat (field wajib `joined_at`, `sales_id`, `package_id`), atau error server saat `syncOdpPort`.
- **Solusi:** Reproduksi, baca `storage/logs/laravel.log`, tampilkan error per field, tambahkan feature test store client.
- **File:** `app/Http/Controllers/ClientController.php`, `app/Http/Requests/StoreClientRequest.php`, `resources/js/pages/clients/Index.vue`, `tests/Feature/` (client)

### ✅ 4. Profile setting → Security tidak bisa dibuka
- **Penyebab asli:** sama dengan #2 — halaman Security minta konfirmasi password, dan konfirmasi itu error SQL. Sudah diperbaiki bersama #2.
- **Penyebab:** route `settings/security` memakai middleware `RequirePassword` (GET) sehingga redirect ke halaman konfirmasi; kemungkinan alur ini rusak di Inertia / `ConfirmPassword` tidak kembali ke tujuan.
- **Solusi:** Perbaiki alur konfirmasi (redirect intended) atau hapus middleware di halaman dan pindahkan proteksi ke aksi sensitif (2FA, passkey) saja.
- **File:** `routes/settings.php`, `app/Http/Controllers/Settings/SecurityController.php`, `resources/js/pages/settings/Security.vue`, `resources/js/pages/auth/ConfirmPassword.vue`, `app/Providers/FortifyServiceProvider.php`

### ✅ 5. Work order teknisi tidak bisa disimpan
- **Penyebab asli:** sama dengan #1. Sudah diperbaiki.
- **Dikerjakan:** tidak ada error server di log. Toast error global (lihat #3) sekarang menampilkan alasan gagal simpan. Perlu dicoba ulang oleh teknisi untuk melihat pesannya.
- **Kemungkinan penyebab:** upload foto ke disk `google` gagal / belum dikonfigurasi, atau validasi (`port_number`, `items`) menolak tanpa pesan.
- **Solusi:** Reproduksi, cek log; buat upload foto non-blocking (fallback disk `public`), tampilkan error validasi, tambah test update WO oleh teknisi.
- **File:** `app/Http/Controllers/Teknisi/WorkOrderController.php`, `app/Http/Requests/Teknisi/UpdateWorkOrderRequest.php`, `resources/js/pages/teknisi/WorkOrders.vue`, `config/filesystems.php`

### ✅ 6. Teknisi edit WO bisa mengubah nama client yang dimaintenance
- **Dikerjakan:** untuk non-admin, server selalu memakai client, teknisi, dan jenis WO yang ditetapkan admin (input dari teknisi diabaikan); dropdown Client/Teknisi/Jenis dikunci di form teknisi. Test ditambahkan.
- **Penyebab:** `UpdateWorkOrderRequest` menerima `client_id`, dan `syncOdpPort` memakai `$workOrder->client->name` sebagai label port. Select client di form edit tidak dikunci.
- **Solusi:** Hapus `client_id` (dan `type`) dari rules/payload update untuk teknisi (hanya admin boleh ganti); kunci select client saat mode edit; teknisi hanya boleh ubah status, catatan, detail teknis, item.
- **File:** `app/Http/Requests/Teknisi/UpdateWorkOrderRequest.php`, `app/Http/Controllers/Teknisi/WorkOrderController.php`, `resources/js/pages/teknisi/WorkOrders.vue`

---

## B. Data Client (Admin)

### ✅ 7. Tambah titik lokasi (sharelok)
- **Dikerjakan:** form client admin sekarang punya kolom "tempel link sharelok" (WhatsApp/Google Maps) yang langsung memindahkan titik di peta — sama seperti form sales. Link singkat (maps.app.goo.gl) belum bisa dibaca.
- **Solusi:** Tambah kolom `location_url` (link Google Maps) di client; field input di form admin & sales; parse lat/long dari link bila memungkinkan; tampilkan tombol "Buka Maps" di detail.
- **File:** migration baru (`clients`), `app/Models/Client.php`, `StoreClientRequest.php`, `UpdateClientRequest.php`, `StoreSalesClientRequest.php`, `UpdateSalesClientRequest.php`, `ClientController.php`, `SalesClientController.php`, `resources/js/pages/clients/Index.vue`, `resources/js/pages/sales/Clients.vue`

### ⬜ 8. Alamat lengkap, Dusun/Desa (dropdown sesuai Excel), Kecamatan hanya Kab. Blitar & Kota Blitar
- **Solusi:**
  - Buat tabel referensi wilayah (kecamatan → desa/dusun) dari Excel yang dikirim, di-seed; hanya kecamatan Kab. Blitar & Kota Blitar.
  - Tambah kolom `village` (desa/dusun) di client; `district` jadi dropdown; desa/dusun dropdown bergantung pada kecamatan terpilih.
  - Kota/provinsi diisi otomatis dari kecamatan (hilangkan input bebas).
- **File:** migration + seeder baru (`regions`/`districts`/`villages`), `app/Models/Client.php`, request client admin & sales, `ClientController.php`, `SalesClientController.php`, `clients/Index.vue`, `sales/Clients.vue`
- **Butuh dari user:** file Excel daftar kecamatan/desa/dusun.

---

## C. Jaringan / Topologi

### ✅ 9. Topologi: cara tambah jaringan belum jelas
- **Dikerjakan:** halaman Topologi ternyata crash saat dibuka (error JS `hasCentered` dipakai sebelum dideklarasikan) — diperbaiki. Tambah tombol "Tambah ODC/ODP di bawahnya" + "Edit" di panel detail saat node diklik (sebelumnya hanya lewat klik-kanan, tidak bisa di HP). Petunjuk di atas halaman diperbarui.
- **Solusi:** Tambah tombol "Tambah OLT / ODC / ODP" langsung di halaman topologi (dialog), plus petunjuk singkat (empty state + panduan).
- **File:** `resources/js/pages/network/Topology.vue`, `resources/js/pages/network/{olts,odcs,odps}/Index.vue`, `resources/js/pages/guide/Index.vue`, `TopologyController.php`

### ✅ 10. Tambah jalur belum bisa; teknisi narik kabel/jaringan baru belum ada
- **Dikerjakan (alur: admin yang bikin jalur):** admin membuat ODP baru di Topologi (klik ODC → "Tambah ODP di bawahnya"), lalu di form WO bagian **Rencana Jalur** memilih ODP (tampil OLT → ODC → ODP), port kosong, dan **kabel yang dibawa (meter)**. Teknisi melihat kartu **Data Lapangan** berisi nama/HP client, alamat + tombol Buka Maps, paket + kecepatan, jalur, port, dan kabel yang dibawa — rencana ini tidak bisa diubah teknisi; teknisi mengisi hasil aktual (kabel terpakai, IP, SN, redaman, foto). WO "Pembukaan Jaringan" memakai biaya Rp400.000/km dari kabel aktual (atau rencana bila aktual kosong). Test ditambahkan.
- **Dikerjakan:** jenis WO baru **Pembukaan Jaringan** (tarik kabel): tidak wajib pilih client, isi ODP tujuan + panjang kabel, biaya per km. Belum: otomatis membuat node/jalur baru di topologi saat WO selesai.
- **Solusi:** Tambah tipe WO baru `pembukaan_jaringan` (tarik kabel/jaringan baru): input titik asal (OLT/ODC/ODP), tujuan, panjang kabel, ODP/ODC baru yang dibuat; saat selesai otomatis membuat/memperbarui node jaringan. Tambah form "jalur" di topologi.
- **File:** migration (enum `work_orders.type` + tabel jalur/kolom kabel), `app/Models/WorkOrder.php`, `Store/UpdateWorkOrderRequest.php`, `WorkOrderController.php`, `resources/js/pages/teknisi/WorkOrders.vue`, `Network/*Controller.php`, `Topology.vue`

---

## D. Work Order & Biaya

### ✅ 11. Akun teknisi PSB: kalau ada client mau pasang harus apa?
- **Dikerjakan (alur):** sales daftar client → admin dapat notifikasi "Client Baru Perlu Dipasang" → klik → form WO PSB client itu langsung terbuka → admin pilih teknisi + pendamping → teknisi dapat notifikasi, kerjakan, isi ODP/port/SN/redaman/foto → Selesai. Tombol "Buat WO PSB" / "Buat WO Maintenance" juga ada di detail client. Panduan (menu Panduan) diperbarui.
- **Solusi (alur):** Sales/admin input client baru → admin otomatis/manual membuat WO PSB ber-teknisi → teknisi menerima notifikasi, membuka WO, mengisi ODP, port (dropdown), SN modem, redaman, foto → status selesai → data client & port terupdate. Buat alur ini terlihat: tombol "Buat WO PSB" di client baru, dan petunjuk di dashboard teknisi + panduan.
- **File:** `clients/Index.vue`, `teknisi/Index.vue`, `teknisi/WorkOrders.vue`, `ClientController.php` (opsional auto-WO), `resources/js/pages/guide/Index.vue`

### ✅ 12. Estimasi biaya salah hitung: tarik kabel dihitung sendiri (pembukaan jaringan), bukan di PSB
- **Dikerjakan:** PSB = biaya tetap Rp100.000. Tarik kabel dihitung di WO "Pembukaan Jaringan" (Rp400.000/km). Panduan diperbarui. Test diperbarui.
- **Solusi:** PSB hanya biaya tetap (`PSB_BASE_FEE`); hapus komponen per-km dari PSB. Biaya tarik kabel dihitung di WO `pembukaan_jaringan` (rate per km/meter, dikonfigurasi).
- **File:** `app/Models/WorkOrder.php` (`calculateTotalCost`, konstanta), `WorkOrderController.php` (`psbFees`), `teknisi/WorkOrders.vue`, tests terkait

### ✅ 13. Estimasi biaya maintenance dihilangkan
- **Dikerjakan:** kotak estimasi biaya disembunyikan untuk maintenance; saat admin membuat WO maintenance, bagian item biaya tidak muncul (diisi teknisi saat edit).
- **Solusi:** Maintenance tidak menampilkan/menghitung estimasi di awal; biaya hanya terisi setelah teknisi memilih item kerusakan.
- **File:** `teknisi/WorkOrders.vue`, `WorkOrder.php`

### ✅ 14. Item biaya maintenance = list kerusakan yang diisi admin
- **Dikerjakan:** menu baru **Teknisi → Daftar Kerusakan** (admin: tambah/edit/hapus, aktif/nonaktif). Teknisi memilih kerusakan dari dropdown; nama & biaya diambil dari daftar di server (tidak bisa diketik bebas). Test ditambahkan.
- **Catatan:** item WO lama yang diketik manual (tanpa referensi daftar) tidak ikut tampil saat WO itu diedit ulang.
- **Solusi:** Buat master `damage_items` (nama kerusakan, biaya default) dengan CRUD admin; di WO maintenance, teknisi memilih dari list (bukan ketik bebas); `work_order_items` menyimpan referensi + snapshot biaya.
- **File:** migration + model + factory + seeder baru (`DamageItem`), controller + request + halaman admin baru, `WorkOrderItem.php`, `WorkOrderController.php`, request WO, `teknisi/WorkOrders.vue`, `routes/web.php`, menu sidebar

### ✅ 15. Setiap teknisi ada pasangannya (biasanya 2 orang)
- **Dikerjakan (pilih per WO):** kolom "Teknisi Pendamping" di form WO (admin). WO tampil & bisa dikerjakan oleh keduanya, keduanya dapat notifikasi, dashboard teknisi ikut menghitung WO sebagai pendamping. Teknisi tidak bisa mengganti pasangan. Test ditambahkan.
- **Solusi:** Tambah relasi pasangan: kolom `partner_id` di `teknisi` (atau tabel `teknisi_teams`); di WO, assign tim (2 teknisi) sehingga keduanya melihat WO yang sama.
- **File:** migration, `app/Models/Teknisi.php`, `WorkOrder.php` (relasi teknisi kedua / pivot), `TeknisiController.php`, `UpdateTeknisiRequest.php`, `WorkOrderController.php` (filter `index` & notifikasi), `teknisi/Index.vue`, `teknisi/WorkOrders.vue`

### ✅ 16. Port yang dicolok = dropdown dari ODP terpasang (sisa port saja)
- **Dikerjakan:** di form WO, port sekarang dropdown berisi port kosong saja (kapasitas splitter − port terpakai). Form client admin sudah memakai dropdown yang sama; form sales tidak memilih ODP/port.
- **Solusi:** Ganti input angka port menjadi `Select` berisi hanya port kosong dari ODP terpilih (kapasitas − port terpakai, kecuali port milik client itu sendiri). Terapkan di form client admin, sales, dan WO. Validasi server tetap.
- **File:** `teknisi/WorkOrders.vue` (sebagian sudah ada logika `port.client_id`), `clients/Index.vue`, `sales/Clients.vue`, `ClientController.php` & `WorkOrderController.php` (kirim daftar port bebas)

---

## E. Sales & Paket

### ✅ 17. Paket client di sales dibedakan per client (mis. Budi-Ira 50 Mbps 110rb, Dodi 15 Mbps 110rb)
- **Dikerjakan:** menu "Paket" jadi **Pricelist**. Paket punya kecepatan (Mbps) dan pemilik: "Umum" (semua sales) atau sales tertentu. Admin bisa buat/atur harga/aktif-nonaktif semua paket dan menentukan pemiliknya; sales bisa buat & edit paket miliknya sendiri (tidak bisa ubah paket umum/milik sales lain). Sales hanya melihat paket umum + miliknya (+ milik atasan/kepala sales). Form client (admin & sales) hanya menawarkan paket dari pricelist sales tersebut, dan server menolak paket di luar pricelist. Test ditambahkan.
- **Penyebab:** paket hanya satu master (`packages.name/price`); kecepatan tidak terpisah dari harga, sehingga paket berbeda dengan harga sama sulit dibedakan.
- **Solusi:** Tambah kolom `speed_mbps` di `packages` dan tampilkan nama paket + kecepatan + harga (mis. "50 Mbps – Rp110.000") di dropdown; izinkan beberapa paket dengan harga sama. Opsional: harga khusus per client (`clients.custom_price`) bila harga bisa berbeda dari master.
- **File:** migration (`packages`), `app/Models/Package.php`, `StorePackageRequest.php`, `UpdatePackageRequest.php`, `PackageController.php`, `packages/Index.vue`, `clients/Index.vue`, `sales/Clients.vue`, `BillingService.php` (jika harga custom)

---

## F. Hasil Crosscheck (Council) — Keamanan, Uang & Kesiapan Tes

### ✅ 18. Backup database sebelum perbaikan & tes berikutnya
- **Dikerjakan:** backup dibuat di `D:\App\laragon\www\rtrw-backups\rtrwnet-20261101-233636.sql` (di luar folder project). Ulangi sebelum tiap sesi tes/migration, dan salin ke luar laptop.
- **Todo:** belum ada backup/rollback untuk database `rtrwnet` (tagihan live, hanya di satu laptop).
- **Solusi:** export database (HeidiSQL Laragon / `mysqldump`) sebelum setiap migration & sesi tes; simpan di luar laptop. Pertimbangkan backup harian otomatis.
- **File:** — (operasional)

### 🟡 19. Lingkungan tes via tunnel belum siap (halaman bisa blank)
- **Dikerjakan:** `APP_LOCALE` sudah `id`. **Sisa (dilakukan sendiri, karena menyangkut dev server yang sedang jalan):** stop `npm run dev`, hapus `public/hot`, `npm run build`, set `APP_URL=https://stb.nopel.cloud` & `APP_DEBUG=false`, lalu `php artisan optimize:clear`.
- **Todo:** `public/hot` berisi `http://[::1]:5173` → lewat tunnel browser tester mencari aset di laptop mereka sendiri; `APP_URL` masih `http://localhost:8010`; `APP_DEBUG=true` → halaman error lengkap (bisa termasuk isi `.env`) terlihat oleh siapa pun yang punya link.
- **Solusi:** saat tes via tunnel: hentikan `npm run dev`, hapus `public/hot`, `npm run build`; set `APP_URL=https://stb.nopel.cloud`, `APP_DEBUG=false`; `php artisan optimize:clear`. Uji dari HP pakai data seluler.
- **File:** `.env`, `public/hot`

### ✅ 20. Login bisa ditebak tanpa batas (efek `trustProxies('*')`)
- **Dikerjakan:** proxy yang dipercaya dibatasi ke tunnel lokal (`127.0.0.1`, `::1`; bisa diubah lewat env `TRUSTED_PROXIES`). Header palsu dari alamat lain diabaikan, dan batas 5x login/menit tidak bisa diakali dengan IP palsu. Redirect tunnel tetap https (dicek ke server lokal). Test ditambahkan.
- **Todo:** semua proxy dipercaya → IP diambil dari header `X-Forwarded-For` yang bisa dipalsukan → batas 5x/menit login per IP bisa diakali dengan ganti IP palsu.
- **Solusi:** percayai hanya alamat tunnel (mis. `127.0.0.1` / IP cloudflared), bukan `*`; atau tambah throttle per username saja. Tambah test.
- **File:** `bootstrap/app.php`, `app/Providers/FortifyServiceProvider.php`

### ✅ 21. Akun teknisi tanpa profil Teknisi dianggap admin di Work Order
- **Dikerjakan:** teknisi tanpa profil sekarang melihat daftar WO kosong dan ditolak (403) saat menyimpan, dengan pesan "Akun Anda belum terhubung ke profil teknisi". Teknisi juga hanya menerima data client dari WO miliknya sendiri. Test ditambahkan.
- **Todo:** `ownTeknisi()` mengembalikan `null` untuk admin **dan** untuk user role teknisi yang belum punya profil → user itu bisa lihat & edit semua WO.
- **Solusi:** bedakan admin vs teknisi; tolak (403) teknisi tanpa profil, seperti `PackageController::ownSales`. Tambah test.
- **File:** `app/Http/Controllers/Teknisi/WorkOrderController.php`

### ⬜ 22. Sales ubah harga paket → tagihan client lama ikut berubah
- **Todo:** tagihan dibuat dari harga paket saat itu (`$client->package->price`); sales kini bisa edit harga paketnya sendiri (bahkan ke 0) tanpa persetujuan/riwayat.
- **Solusi:** pilih salah satu: (a) perubahan harga oleh sales perlu persetujuan admin, atau (b) harga paket dikunci jika sudah dipakai client — buat paket baru untuk harga baru, atau (c) simpan harga per client saat berlangganan. Catat riwayat perubahan harga.
- **File:** `app/Http/Controllers/PackageController.php`, `app/Services/BillingService.php`, migration (jika snapshot harga)
- **Butuh keputusan:** opsi a/b/c.

### ✅ 23. Biaya WO Pembukaan Jaringan bisa digelembungkan
- **Dikerjakan:** biaya jaringan sekarang dihitung dari **kabel rencana yang diisi admin** saja; kabel aktual dari teknisi hanya dicatat (maks 20.000 m). Test ditambahkan.
- **Todo:** biaya jaringan dihitung dari "kabel terpakai aktual" yang diisi teknisi tanpa batas atas (isi 50.000 m → Rp20 juta).
- **Solusi:** batasi kabel aktual (mis. maks rencana + toleransi), atau biaya dihitung dari rencana admin dan selisih perlu persetujuan admin.
- **File:** `app/Models/WorkOrder.php`, `app/Http/Requests/Teknisi/UpdateWorkOrderRequest.php`

### ✅ 24. Pembayaran bisa tercatat dobel
- **Dikerjakan:** bayar cash mengunci baris tagihan (`lockForUpdate`) dalam transaksi, menolak tagihan yang sudah lunas dan pembayaran yang melebihi sisa tagihan (dengan pesan jelas); webhook Midtrans yang terkirim ulang diabaikan bila tagihan sudah lunas. Test dobel-submit, lebih bayar, dan webhook ulang ditambahkan.
- **Todo:** bayar cash tidak menolak kiriman ganda (dobel klik / retry saat tunnel lambat) dan tidak cek invoice sudah lunas; webhook Midtrans yang terkirim ulang membuat pembayaran baru; pelunasan/komisi tanpa row lock.
- **Solusi:** cek status lunas + `lockForUpdate` dalam transaksi; webhook idempoten (unik per `order_id`/transaction id); tombol bayar dinonaktifkan saat proses. Tambah test pembayaran dobel/bersamaan.
- **File:** `app/Services/BillingService.php`, `app/Http/Controllers/Billing/InvoiceController.php`, `app/Http/Controllers/Webhooks/MidtransWebhookController.php`, `app/Services/CommissionService.php`

### ✅ 25. Pesan error masih bahasa Inggris
- **Dikerjakan:** `APP_LOCALE=id` + `lang/id/validation.php` & `lang/id/auth.php` dengan nama kolom sesuai layar (mis. "Tgl. Pasang wajib diisi."). Test ditambahkan.
- **Todo:** `APP_LOCALE=en`, belum ada file bahasa → toast "Gagal menyimpan: The joined at field is required."
- **Solusi:** set `APP_LOCALE=id` + file `lang/id/validation.php` dengan nama field yang mudah dimengerti (mis. `joined_at` → "Tgl. Pasang").
- **File:** `.env`, `lang/id/validation.php` (baru), `config/app.php`

### ✅ 26. Panduan & label tidak konsisten
- **Dikerjakan:** Panduan: tambah "Client mau pasang, harus apa?", "Mau tarik jalur / jaringan baru?", dan "Arti istilah" (PSB, OLT/ODC/ODP, port, redaman); Topologi tidak lagi menyuruh klik kanan; "Paket" → "Pricelist" (sales bisa buat paket sendiri). Form WO: "PSB (Pasang Baru)", status "Menunggu", "Detail PON" → "Hasil Pemasangan", hint biaya & teks menu disamakan.
- **Todo:** Panduan masih "klik kanan" di Topologi & menu "Client → Paket" (sekarang Pricelist, sales bisa edit); hint "Kabel Dipakai" vs label "Kabel Terpakai Aktual"; "Network → Topologi" vs sidebar "Master Data → Topologi"; "Detail PON", "PSB", "Pending" tidak dijelaskan/bahasa campur; belum ada panduan per tugas ("Client mau pasang, harus apa?", "Mau tarik jalur baru?").
- **Solusi:** samakan label; jelaskan PSB = Pasang Baru; ganti istilah teknis; tambah bagian Panduan berbasis tugas (checklist langkah demi langkah).
- **File:** `resources/js/pages/guide/Index.vue`, `resources/js/pages/teknisi/WorkOrders.vue`

### ✅ 27. Form Work Order membingungkan
- **Dikerjakan:** "Jenis" sekarang di atas "Client"; kolom hasil teknisi (kabel aktual, IP, SN, redaman, foto) tidak muncul saat admin membuat WO baru; ODP & port rencana admin dikunci untuk teknisi (dropdown nonaktif + dikunci juga di server; teknisi hanya boleh mengisi bila admin mengosongkannya). Test ditambahkan.
- **Todo:** admin yang membuat WO melihat kolom hasil teknisi (kabel aktual, IP, SN, redaman, foto); opsi "Tanpa client" baru muncul setelah pilih jenis Pembukaan Jaringan (Client ada di atas Jenis); teknisi masih bisa mengganti ODP padahal rencana jalur seharusnya terkunci.
- **Solusi:** sembunyikan kolom hasil saat admin membuat WO baru; taruh "Jenis" sebelum "Client"; kunci ODP/port untuk teknisi (atau perlu persetujuan admin bila berubah di lapangan).
- **File:** `resources/js/pages/teknisi/WorkOrders.vue`, `app/Http/Requests/Teknisi/UpdateWorkOrderRequest.php`

### ⬜ 28. Data awal untuk tes belum diisi
- **Todo:** Daftar Kerusakan masih kosong (teknisi tidak bisa isi biaya maintenance); semua paket masih "Umum".
- **Solusi:** admin isi 5–10 kerusakan (patchcord, konektor, ONT, adaptor, kabel drop, …) dan tentukan pemilik + kecepatan paket. Opsional: seeder daftar kerusakan default.
- **File:** — (data) / `database/seeders/` (opsional)

### ✅ 29. Cek port terpakai tidak jalan untuk WO tanpa client
- **Dikerjakan:** pengecekan port sekarang aman untuk WO tanpa client. Test ditambahkan.
- **Todo:** validasi port memakai `client_id != ?`; bila client kosong (WO jaringan) pengecekan tidak pernah menolak.
- **Solusi:** abaikan/larang port untuk WO jaringan, atau pakai `whereNotNull` + perbandingan yang aman null.
- **File:** `app/Http/Requests/Teknisi/StoreWorkOrderRequest.php`, `UpdateWorkOrderRequest.php`

### ✅ 30. Polling real-time dibuat lebih hemat
- **Dikerjakan:** refresh otomatis tiap 10 detik dilewati saat tab tidak dibuka, saat dialog/form sedang terbuka, atau saat refresh sebelumnya belum selesai; tanpa progress bar. Teknisi tidak lagi menerima seluruh daftar client.
- **Todo:** tiap 10 detik semua data halaman dimuat ulang (berat lewat tunnel, dan teknisi ikut menerima seluruh daftar client).
- **Solusi:** muat ulang hanya data utama (`only`), jeda saat form/dialog terbuka, tampilkan label "Terakhir diperbarui jam …"; batasi daftar client untuk teknisi. Opsi real-time instan: Laravel Reverb (dependency baru, perlu persetujuan).
- **File:** `resources/js/layouts/AppLayout.vue`, `app/Http/Controllers/Teknisi/WorkOrderController.php`

### ⬜ 31. Sisa #10: topologi otomatis dari WO jaringan selesai
- **Todo:** WO Pembukaan Jaringan yang selesai belum memperbarui topologi (panjang kabel antar node belum tercatat) → peta bisa beda dengan kondisi lapangan.
- **Solusi:** saat WO jaringan selesai, catat panjang kabel aktual ke ODP tujuan & tandai jalur aktif di topologi.
- **File:** `WorkOrderController.php`, migration (`odps.cable_from_parent_m`), `TopologyTest.vue`

### ⬜ 32. Operasional: laptop sebagai server tunggal
- **Todo:** jika laptop sleep / URL tunnel berubah, aplikasi mati; penagihan otomatis bulanan & notifikasi jatuh tempo butuh scheduler yang berjalan.
- **Solusi:** matikan sleep saat tes, jalankan `php artisan schedule:work`; rencanakan pindah ke server/VPS sebelum dipakai penuh.
- **File:** — (operasional)

## G. Hasil Evaluasi Lapangan (Council: Sales / Collector / Teknisi)

### ✅ 33. Client baru dari sales langsung "Aktif" → ditagih sebelum dipasang
- **Dikerjakan:** status baru `pending_installation` ("Menunggu Pasang"). Client yang diinput sales otomatis berstatus ini dan dilewati generator tagihan; saat WO **PSB** ditandai Selesai, status berubah ke Aktif. Admin juga bisa memilih status ini di form client.
- **File:** migration `add_pending_installation_status_to_clients_table`, `Client.php`, `SalesClientController.php`, `Teknisi/WorkOrderController.php`, `clients/Index.vue`, `sales/Clients.vue`

### ✅ 34. Collector hanya melihat tagihan ≤3 hari & tanpa desa → tidak bisa menyusun rute
- **Dikerjakan:** kolom Desa + filter per desa (dengan jumlah tagihan), tombol "Semua belum lunas" (`?all=1`). Default tetap ≤3 hari / terlambat.
- **File:** `Billing/CollectorController.php`, `LoadsInvoiceClientDetails.php`, `collector/Index.vue`

### ✅ 35. Istilah menu membingungkan & aturan tersembunyi
- **Dikerjakan:** label baru (Tagih Pelanggan, Rekap & Setoran, Terima Bayaran, Work Order (Tugas), Daftar Teknisi, Lengkapi Data Jaringan); penjelasan satu baris di layar Komisi, Client Saya, Work Order, Lengkapi Data Jaringan, Tagih Pelanggan.
- **File:** `AppSidebar.vue`, `sales/Commissions.vue`, `sales/Clients.vue`, `teknisi/*.vue`, `collector/*.vue`, `guide/Index.vue`

### ✅ 36. Uang tunai di collector tidak bisa dicocokkan dengan setoran
- **Dikerjakan:** kolom `payments.deposited_at` & `deposit_received_by`. Rekap & Setoran menampilkan uang tunai yang belum disetor per collector (semua periode); admin menekan **Terima Setoran** → semua pembayaran tunai collector itu ditandai disetor, dicatat admin penerima & waktunya, dan ditolak bila jumlahnya berubah sejak halaman dibuka. Pembayaran tetap tidak bisa diedit/dihapus dari aplikasi.
- **File:** migration `add_deposit_columns_to_payments_table`, `Payment.php`, `Billing/CashDepositController.php`, `collector/Recap.vue`

### ✅ 37. Pelanggan tidak menerima bukti bayar tunai
- **Dikerjakan:** link "Kirim bukti via WA" di riwayat pembayaran (dialog detail invoice) — pesan berisi nama, periode, jumlah, tanggal, penerima.
- **File:** `components/billing/InvoiceDetailDialog.vue`

### ⬜ 38. Notifikasi hanya lonceng in-app
- **Todo:** orang lapangan jarang membuka app; reminder 08:00 tidak terbaca.
- **Solusi:** kirim notifikasi lewat WhatsApp gateway (butuh layanan pihak ketiga) atau Web Push (PWA).

### ⬜ 39. Form berat saat sinyal jelek, tanpa draf/offline
- **Todo:** upload foto ke Google Drive bisa gagal di lokasi; data hilang → staf kembali ke WA.
- **Solusi:** simpan draf form di perangkat, antrian upload foto; untuk WO, wajibkan minimal foto + port ODP, sisanya bisa dilengkapi belakangan.

### ⬜ 40. Alur isolir & uji lapangan
- **Todo:** belum ada status/alur untuk pelanggan menunggak (isolir); belum ada uji langsung di HP staf.
- **Solusi:** tentukan aturan isolir bersama owner; uji lapangan setengah hari per role sebelum menambah fitur baru.

---

## Urutan Pengerjaan yang Disarankan
1. Bug kritis: #3, #4, #5, #6, #2, #1
2. Data client: #7, #8, #16, #17
3. Work order & biaya: #12, #13, #14, #15, #11
4. Jaringan: #9, #10
5. **Sebelum tes berikutnya:** #18 → #19 → #20, #21, #23, #24 → #22 (butuh keputusan) → #28
6. **Kejelasan untuk staf:** #25, #26, #27
7. **Lanjutan:** #29, #30, #31, #32, #8
8. **Hasil evaluasi lapangan:** #38 → #39 → #40
9. Test (Pest) + `vendor/bin/pint --dirty` untuk setiap perubahan
