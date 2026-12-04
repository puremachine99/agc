# TODO Revisi Teknisi, Work Order, dan Finance

Sumber: catatan Alfan 2 Des 2026 (Teknisi Maintenance, Teknisi PSB, Teknisi Admin PSB, Teknisi Admin Maintenance, Teknisi Jalur Baru, Teknisi Admin Work Order, Bug, Finance).

Tujuan: teknisi di lapangan hanya melihat yang perlu dikerjakan, admin menyiapkan tugas lengkap (calon PSB, opsi kerusakan, jalur), dan semua biaya masuk ke Finance sebagai pengeluaran.

## Pembagian model AI

| Model | Dipakai untuk |
| --- | --- |
| **Haiku 5.5** | Menyembunyikan menu/kolom, label, teks. |
| **Sonnet 5.5** | Halaman dan dialog Vue, form, tampilan peta dan foto. |
| **Opus 5.5** | Skema database, alur status work order, logika biaya ke finance, diagram topologi per PON. |

Aturan tiap fase: tulis atau perbarui test Pest, jalankan test dengan bypass config cache (repo ini = production, lihat memory), lalu `vendor/bin/pint --dirty --format agent`. Migration tidak dijalankan di production tanpa persetujuan dan `db:backup`.

---

## Kondisi sekarang (hasil cek kode)

- `WorkOrder`: tipe `maintenance`, `psb`, `jaringan`. Ada `partner_teknisi_id`, `planned_cable_m`, `total_cost` (PSB Rp100.000 flat, jaringan Rp400.000/km, maintenance = jumlah item kerusakan). Dihitung di `WorkOrder::calculateTotalCost()`.
- Halaman teknisi: [Index.vue](resources/js/pages/teknisi/Index.vue), [Clients.vue](resources/js/pages/teknisi/Clients.vue), [WorkOrders.vue](resources/js/pages/teknisi/WorkOrders.vue) (1243 baris), dengan controller di `app/Http/Controllers/Teknisi`.
- Pengeluaran: tabel `expenses`, 7 kategori tetap di `Expense::CATEGORIES`, halaman [Operasional.vue](resources/js/pages/finance/Operasional.vue).
- Upah teknisi (`work_orders.total_cost`) belum masuk Finance (lihat [todo-finance.md](todo-finance.md)).
- **Penyebab bug tanggal Operasional:** `Expense` memakai cast `'spent_at' => 'date'`. Saat dikirim ke Inertia, Laravel mengubahnya jadi ISO UTC (`2026-11-30T17:00:00.000000Z` untuk 1 Des jam 00:00 WIB), lalu [Operasional.vue:168](resources/js/pages/finance/Operasional.vue#L168) memotong 10 karakter pertama menjadi `2026-11-30`. Setel 2 Des muncul 1 Des, persis seperti laporan.

---

## Fase 0: Bug tanggal Finance Operasional (selesai 2 Des 2026)

- [x] Cast `date` diganti `date:Y-m-d` di `Expense.spent_at`, `Invoice.due_date`, `Invoice.collect_on`, `Client.joined_at`, `CollectionAttempt.next_visit_on`. Tanggal murni tidak lagi dikirim sebagai ISO UTC, jadi `slice(0, 10)` di Vue tidak mundur sehari.
- [x] Test di `ExpenseTest.php` untuk 1 Des, 31 Des, dan 1 Jan. Seluruh suite lolos kecuali `TrustedProxyTest` yang gagal karena `APP_URL` https dari `.env` production (tidak terkait).
- [x] Data lama tidak perlu dimigrasi, tanggal di database sudah benar.

## Fase 1: Penyederhanaan tampilan teknisi (Haiku 5.5 / Sonnet 5.5)

### Teknisi Maintenance
- [x] Dialog update: tombol Simpan dan Batal hilang kecuali layar dikecilkan 50%. Penyebabnya konten dialog lebih tinggi dari layar. Jadikan footer dialog `sticky bottom-0` dan isi dialog `max-h-[90dvh] overflow-y-auto`. Uji di layar HP.
- [x] Teknisi pendamping bisa diisi teknisi utama: buang larangan "pendamping tidak boleh sama dengan utama" di form dan validasi (cek `WorkOrderController` dan request-nya), tapi tetap tolak pasangan yang kosong-kosong.
- [x] Sembunyikan bagian "Hasil pemasangan" untuk work order `maintenance`.
- [x] Hapus kolom biaya di Daftar Kerusakan (`damage_items`): biaya tidak lagi dihitung dari item kerusakan. Lihat Fase 5 untuk cara upah teknisi dicatat.
- [x] Hapus menu Daftar Client dari sidebar teknisi ([Clients.vue](resources/js/pages/teknisi/Clients.vue)). Pertahankan izin dan route untuk admin, cukup sembunyikan dari role teknisi.
- [x] Hapus menu Topologi dari sidebar teknisi (diganti diagram per PON di Fase 3).
- [x] Hapus menu Kolektor dari sidebar teknisi.
- [x] Menu di sidebar mengikuti izin, jadi cukup cabut izin `network.view`, `network_clients.view`, `collector.view` dari role teknisi di `RoleSeeder`/katalog, jangan menghapus fiturnya.
- [x] Tampilan info work order: tampilkan peta lokasi client dan foto rumah client (lihat Fase 2 untuk datanya).

### Teknisi PSB
- [x] Pilihan client diambil dari **client baru** (calon PSB) yang ditugaskan admin atau dari sales. Kalau belum ada, tampilkan menu "Tambahkan client" tepat di bawah kolom client.
- [x] Hapus "Estimasi pemasangan".
- [x] Hapus "Buat ODP" dari form teknisi PSB.
- [x] Tampilkan lokasi PSB (peta), tombol WhatsApp ke nomor client, dan foto rumah kalau ada, semuanya dari penugasan admin.

Catatan pengerjaan 2 Des 2026:
- Menu disembunyikan lewat migration `2026_12_02_133744_revoke_field_menus_from_teknisi_role.php`: role sistem `teknisi` kehilangan `network.*`, `network_clients.*`, dan semua `collector.*` (satu izin `collector.*` saja sudah membuka menu Kolektor). Role kustom tidak diubah. Berlaku setelah migration dijalankan.
- Daftar Kerusakan: kolom/isian biaya dihapus dari UI, `cost` jadi opsional (default 0). Total biaya maintenance di work order jadi Rp0 sampai Fase 5 menentukan upah manual.
- Blok "Estimasi Biaya" dihapus dari dialog work order untuk PSB dan jaringan (permintaan Jalur Baru poin 1 ikut tercakup di UI). Perhitungan `total_cost` di backend belum diubah, itu Fase 5.
- Sisa Fase 1: pilihan client di form PSB masih daftar semua client (belum difilter ke calon PSB), dan tombol "Tambah Calon PSB" ada di header halaman, bukan tepat di bawah kolom client.

## Fase 2: Data calon PSB oleh Teknisi Admin PSB (Opus 5.5 untuk skema, Sonnet 5.5 untuk UI)

Menu "Data calon PSB" menggantikan "Rencana jalur".

- [x] Cek dulu apa yang sudah ada: `Client` sudah punya `latitude`, `longitude`, `phone`, `package_id`, status `pending_installation`, dan ada model `ClientPhoto`. Pakai ulang, jangan buat tabel baru kecuali perlu.
- [x] Form calon PSB: nama, paket, foto rumah (unggah, bisa kamera HP), lokasi (pilih di peta atau tombol "pakai lokasi saya"), nomor WA.
- [x] Calon PSB bisa diedit oleh teknisi yang ditugaskan (cek lewat `WorkOrder::isAssignedTo`), bukan teknisi lain.
- [x] Hapus menu/halaman "Rencana jalur"; semua isinya sudah ada di Data calon PSB.
- [x] Foto rumah disimpan di disk privat dan disajikan lewat route yang mengecek izin, sama seperti bukti transfer.
- [x] Test: teknisi yang ditugaskan bisa edit, teknisi lain 403, foto tidak bisa diakses tanpa izin.

## Fase 3: Topologi sederhana per PON untuk Maintenance (Opus 5.5)

- [x] Ganti menu Topologi teknisi dengan diagram satu jalur saja: **OLT -> PON -> ODC -> ODP -> semua client**, hanya untuk PON tempat client yang rusak berada.
- [x] Input: client (atau work order) yang rusak, lalu cari rantainya lewat `client -> odp -> odc -> pon -> olt`. Semua node yang ditampilkan harus terdaftar di sistem.
- [x] Sorot node/jalur tempat client yang rusak, dan tampilkan client lain dalam ODP yang sama.
- [x] Pakai ulang `splitterChain.ts` dan komponen diagram yang ada di [Topology.vue](resources/js/pages/network/Topology.vue), jangan menulis ulang. Pisahkan jadi komponen kecil `PonChainDiagram.vue`.
- [x] Tampilkan di dalam detail work order maintenance, tidak sebagai menu terpisah.
- [x] Kalau client belum punya ODP/ODC, tampilkan pesan jelas "Client belum terdaftar di jaringan" dan jangan error.
- [x] Test: rantai lengkap, rantai terputus (client tanpa ODP), dan teknisi yang tidak ditugaskan tidak bisa membuka.

Catatan pengerjaan Fase 3 (2 Des 2026, sudah live): `PonDiagramService` membangun pohon satu PON (OLT, nomor PON, ODC termasuk ODC sambungan, ODP termasuk ODP sambungan, semua client) dari ODP client. Endpoint `teknisi.work-orders.pon-diagram` (admin atau teknisi yang ditugaskan). Komponen `components/teknisi/pon/PonChainDiagram.vue` tampil di dialog WO maintenance: jalur client ditandai biru, client ditandai merah, client nonaktif putus-putus, dBm keluaran ODC/ODP ikut tampil. Catatan: tidak memakai ulang kanvas Topology.vue (terlalu berat untuk HP), cukup pohon sederhana sesuai permintaan "topologi simple". Test: `tests/Feature/Teknisi/PonDiagramTest.php`.

## Fase 4: Opsi kerusakan dan penyiapan alat oleh Teknisi Admin Maintenance (Opus 5.5)

- [x] Admin memilih satu atau banyak **opsi kerusakan** saat membuat work order maintenance: ganti modem, ganti adaptor, cek kabel, ganti router, tambah kabel LAN, dan seterusnya. Daftar opsi bisa dikelola admin (pakai ulang `damage_items` sebagai daftar opsi, tanpa harga).
- [x] Tampilkan sebagai "Yang harus dibawa" di layar teknisi sebelum berangkat.
- [x] **Ganti modem:** teknisi wajib mengisi SN modem baru sebelum work order bisa diselesaikan. Simpan ke `clients.modem_sn` dan catat SN lama di log/riwayat work order.
- [x] **Alat tambahan** (router, kabel LAN, power bank modem) untuk maintenance dan PSB: bisa dipilih di work order, dan langsung dicatat sebagai pengeluaran di Finance (lihat Fase 6).
- [x] Test: tidak bisa selesai tanpa SN baru bila opsi ganti modem dipilih; SN baru tersimpan ke client.

Catatan pengerjaan Fase 4 (2 Des 2026, sudah live): `damage_items` dapat `category` (repair/equipment) dan `requires_modem_sn`; `work_order_details.previous_modem_sn` mencatat SN lama. Opsi default dari `DamageItemSeeder` (sudah dijalankan di production). Admin memilih item saat membuat WO maintenance (perbaikan + alat) atau PSB (alat saja); baris WO menampilkan "Bawa: ...". Ganti modem wajib SN baru yang beda dari SN lama; SN baru masuk ke client saat ACC. Alat tambahan baru tercatat di WO, **belum** jadi pengeluaran Finance karena belum ada harga per alat, menunggu Fase 6.

## Fase 5: Teknisi Jalur Baru (Opus 5.5 untuk biaya, Sonnet 5.5 untuk UI)

- [x] Hapus "Estimasi biaya" (`planned_cable_m`-based fee, `JARINGAN_FEE_PER_KM`). Semua biaya masuk ke Finance sebagai pengeluaran.
- [x] Teknisi **freelance**: ada daftar biaya yang diisi admin. Teknisi **sendiri** (karyawan): ada isian "dapat uang lembur atau tidak" (ya/tidak dan nominal bila ya).
- [x] Jalur dari OLT/ODC/ODP ke tujuan: pilih **tag peta** saja, ditambah kolom catatan di bawahnya. Hapus input rute lama.
- [x] Estimasi kabel diisi manual oleh admin (kolom `planned_cable_m` tetap, tapi tidak lagi menghitung biaya).
- [x] Putuskan nasib `total_cost` di `work_orders`: simpan sebagai "upah" yang diisi manual (bukan dihitung), supaya laporan lama tetap terbaca. Hapus `calculateTotalCost()` dan konstanta tarif, atau biarkan hanya untuk data lama.
- [x] Test: work order jaringan tanpa estimasi biaya tetap bisa dibuat; biaya freelance tercatat sebagai pengeluaran.

Catatan pengerjaan Fase 5 (2 Des 2026, sudah live): tarif tetap PSB Rp100.000 dan Rp400.000/km dihapus. `teknisi.employment` (karyawan/freelance, diatur di Daftar Teknisi). Admin mengisi `labor_cost` per WO: "Upah freelance" atau "Uang lembur (kosongkan bila tidak ada)"; `total_cost` = angka itu. Saat WO ditutup, upah/lembur jadi pengeluaran kategori Gaji (sekali per WO, bersama opsi berharga). Jalur baru: ODP asal + titik tujuan di peta (`route_latitude/longitude`, komponen `LocationField`) + `route_note`; teknisi melihat link peta dan catatan, tidak bisa mengubah upah/jalur. WO lama tetap menyimpan `total_cost` tarif lama sebagai riwayat. Bagian "daftar biaya freelance" dibuat sebagai isian per WO, belum tabel tarif per jenis pekerjaan.

## Fase 6: Finance, pengeluaran per client dan tetap (Opus 5.5)

Dilakukan bersama [todo-finance.md](todo-finance.md).

- [x] **Pengeluaran per client** (modal pemasangan): Modem, Adaptor, Kabel, Patchcord, Sleeve, Bandwidth. Tiap item punya nominal dan terhubung ke client (kolom `client_id` nullable di `expenses`, plus `item` atau kategori baru).
- [x] **Pengeluaran tetap:** Bandwidth, Bulanan Bank, Sewa, Gaji Karyawan & Freelance, Perawatan alat, dan lainnya. Admin bisa menambah kategori sendiri (kategori bukan lagi konstanta di kode, pindah ke tabel `expense_categories` atau pengaturan).
- [x] Opsi pengeluaran berulang bulanan (template) supaya pengeluaran tetap tidak diketik ulang tiap bulan.
- [ ] **Alat pinjaman** (router, power bank modem, kabel LAN yang dipinjamkan ke client): saran praktik terbaik, catat sebagai **aset yang dipinjamkan** dan bukan pengeluaran habis pakai, karena barangnya kembali. Sementara tidak ada modul aset, catat sebagai pengeluaran kategori "Perangkat dipinjamkan" yang terhubung ke client, dan beri status "dikembalikan" supaya bisa dikeluarkan dari modal bila kembali. Putuskan bersama Alfan kalau perlu modul aset penuh.
- [x] Alat tambahan dari work order (Fase 4) otomatis membuat baris pengeluaran per client.
- [x] Biaya freelance dan lembur dari work order (Fase 5) otomatis masuk pengeluaran kategori "Gaji & Upah".
- [x] Test dengan contoh hitungan: client baru dengan modem 250rb, adaptor 50rb, kabel 100rb menghasilkan modal 400rb; angka sama di halaman Operasional dan Dashboard Finance.

Catatan pengerjaan Fase 6 (2 Des 2026, sudah live): tabel `expense_categories` (16 kategori awal dalam grup tetap, per client, lainnya; admin tambah/nonaktifkan lewat tombol "Kategori" di Operasional). `expenses` dapat `client_id` dan `work_order_id`; kategori grup per client wajib pilih client. Opsi work order (`damage_items`) bisa diberi "Catat ke Finance sebagai" + harga; saat WO ditutup (ACC) harganya jadi pengeluaran client itu, sekali per WO. Harga opsi tidak lagi dihitung sebagai biaya teknisi (`total_cost` maintenance = 0 sampai Fase 5). **Belum:** template pengeluaran rutin bulanan; status "dikembalikan" untuk alat pinjaman (menunggu jawaban Alfan); biaya freelance/lembur (Fase 5). Harga opsi di Daftar Kerusakan masih 0, perlu diisi admin.

## Fase 7: Work order, pantauan oleh Teknisi Admin (Sonnet 5.5, alur status oleh Opus 5.5)

- [x] Halaman admin yang menampilkan work order yang sudah diberikan ke teknisi beserta statusnya: **Sudah clear** atau **Belum clear**.
- [x] Status baru "menunggu persetujuan admin" saat teknisi menandai selesai. Admin menekan **ACC clear** untuk menutup, atau **Belum clear** dengan catatan, lalu teknisi mendapat notifikasi (pakai sistem notifikasi yang ada) dan work order kembali ke teknisi.
- [x] Izin baru di `PermissionCatalog`, misalnya `work_orders.approve`.
- [x] Biaya/upah baru dihitung masuk Finance setelah admin ACC clear.
- [x] Test: teknisi tidak bisa menutup sendiri; admin menolak mengirim notifikasi; tanpa izin tidak bisa ACC.
- [ ] Catatan Alfan "2. Lupa" belum jelas: tanyakan ke Alfan, jangan ditebak.

Catatan pengerjaan Fase 7 (2 Des 2026): status baru `awaiting_approval` ("Menunggu ACC") plus kolom `review_note`, `reviewed_by`, `reviewed_at` (migration `2026_12_02_143724`). User tanpa `work_orders.approve` yang memilih "Selesai" otomatis mengirim ke ACC; admin (izin `work_orders.approve`, role admin punya otomatis) menekan ACC clear (WO ditutup, data ODP/IP/SN tersalin ke client, client PSB aktif) atau Belum clear dengan catatan (kembali "Dikerjakan", catatan tampil merah di baris). Notifikasi ke approver saat masuk ACC dan ke teknisi saat di-review. Banner jumlah "menunggu ACC" di halaman Work Order. Poin biaya ke Finance menunggu Fase 5/6. Test: `tests/Feature/Teknisi/WorkOrderApprovalTest.php`.

## Fase 8: Hapus transaksi Denny (DIABAIKAN, keputusan 2 Des 2026)

Permintaan Alfan untuk menghapus 1 transaksi collector/sales Dodik a/n Denny (komisinya sudah dibayar, jadi aplikasi menolak) **tidak dikerjakan**. Tidak ada perubahan data di production untuk item ini.

- [x] Diabaikan atas keputusan owner. Tidak ada tindak lanjut.
- Catatan kalau muncul lagi: aplikasi memang menolak menghapus pembayaran yang komisinya sudah `paid` (`revokeSettlementCommissions`). Jalur yang aman adalah fitur "koreksi komisi sudah dibayar", bukan SQL manual.

---

## Urutan pengerjaan yang disarankan

1. Fase 0 (bug tanggal, kecil dan langsung terasa).
2. Fase 1 (penyederhanaan tampilan, risiko rendah).
3. Fase 2 lalu Fase 7 (data calon PSB dan alur ACC).
4. Fase 4, 5, 6 (opsi kerusakan, jalur baru, finance). Ketiganya saling terkait lewat biaya, jadi kerjakan berurutan.
5. Fase 3 (diagram PON). Fase 8 diabaikan.

## Pertanyaan yang tetap perlu ditanyakan ke Alfan

- Isi poin "2. Lupa" di Teknisi Admin Work Order.
- Alat pinjaman: cukup dicatat sebagai pengeluaran, atau butuh modul aset yang bisa dilacak kembali?

Catatan pengerjaan Fase 2 (2 Des 2026):
- Kolom baru `clients.house_photo_path` (migration `2026_12_02_134902`), foto di disk privat `local/house-photos`, disajikan lewat `teknisi.work-orders.house-photo` (hanya admin/`work_orders.assign`/`view_all` atau teknisi yang ditugaskan). Path tidak ikut ke payload halaman, diganti `has_house_photo`.
- `ProspectController`: `POST teknisi/prospects` (izin `work_orders.create`) menambah calon PSB berstatus `pending_installation`; `PUT teknisi/work-orders/{id}/prospect` mengubah nama, paket, WA, alamat, lokasi, dan foto, hanya untuk WO PSB dengan client yang belum terpasang. Dialog `ProspectDialog.vue`, ada tombol "Pakai lokasi saya".
- Dialog work order menampilkan "Info Client" (alamat, WhatsApp, link peta, foto rumah) dan bagian "Rencana Jalur" disembunyikan untuk admin saat WO PSB. Teknisi tetap mengisi "Hasil Pemasangan".
- Test: `tests/Feature/Teknisi/ProspectTest.php`.

## Status akhir (2 Des 2026)

Selesai dan live: Fase 0 sampai 7 (Fase 8 diabaikan). Tambahan terakhir: pilihan client WO PSB hanya calon PSB (`pending_installation`) dengan tombol "Tambahkan calon client" di bawah kolom client (client baru otomatis terpilih); pengeluaran bisa ditandai rutin bulanan dan disalin ke bulan berikutnya lewat tombol "Salin pengeluaran rutin" (sekali per bulan, tanggal sama).

Masih terbuka, menunggu jawaban Alfan:
- Alat pinjaman: cukup dicatat sebagai pengeluaran "Perangkat Dipinjamkan" per client (sudah jalan), atau perlu status "dikembalikan" / modul aset?
- Poin "2. Lupa" di Teknisi Admin Work Order.

Perlu diisi admin di aplikasi: harga opsi di Daftar Kerusakan (masih Rp0), status Freelance/Karyawan tiap teknisi, centang "rekening admin" untuk collector, dan rekening admin di dialog pembayaran.
