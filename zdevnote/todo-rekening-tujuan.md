# TODO Rekening Tujuan Transfer: Setor atau Langsung ke Admin

Latar belakang (chat 2 Des 2026): pembayaran transfer pelanggan bisa masuk ke **rekening collector sendiri** atau ke **rekening admin**. Payment gateway belum ada, jadi hanya ada Tunai dan Transfer.

Aturan yang disepakati:

| Kasus | Uang ada di | Collector harus setor? | Collector dapat |
| --- | --- | --- | --- |
| Tunai | Collector | Ya | Komisi |
| Transfer ke rekening collector sendiri | Collector | Ya | Komisi |
| Transfer ke rekening admin | Admin | **Tidak** | Hanya komisi |

Status "Di collector" otomatis berubah jadi "Di admin" kalau collector itu memakai rekening admin. Yang ditambah hanya status/atribut di pembayaran, bukan alur baru.

## Pembagian model AI

| Model | Dipakai untuk |
| --- | --- |
| **Haiku 5.5** | Label, teks, badge, kolom tambahan di tabel. |
| **Sonnet 5.5** | Form, halaman, komponen UI. |
| **Opus 5.5** | Skema database, logika "uang ada di mana", scope saldo collector, semua yang harus cocok dengan Rekap & Setoran dan finance. |

Aturan tiap fase: tulis atau perbarui test Pest, jalankan `php artisan test --compact` untuk file terkait (dengan bypass config cache, lihat memory), lalu `vendor/bin/pint --dirty --format agent`.

---

## Kondisi sekarang (hasil cek kode)

- `payments.method` = `cash` / `transfer` / `midtrans`. `Payment::HELD_METHODS = ['cash','transfer']` ([Payment.php:25](app/Models/Payment.php#L25)).
- Scope `undepositedCash` menganggap **semua** cash dan transfer yang punya `collector_id` sebagai uang yang dipegang collector ([Payment.php:33](app/Models/Payment.php#L33)). Jadi transfer ke rekening admin saat ini ikut terhitung sebagai utang setoran. Ini yang harus dibedakan.
- `BillingService::payCash()` menyimpan `reference` saja, tanpa bukti, tanpa info rekening ([BillingService.php:507](app/Services/BillingService.php#L507)).
- `BillingService::markPaid()` untuk transfer sudah mengosongkan `collector_id` ([BillingService.php:579](app/Services/BillingService.php#L579)). Perilaku ini jangan rusak.
- `PayInvoiceCashRequest` menerima `method` cash/transfer dan `reference`, tanpa bukti ([PayInvoiceCashRequest.php](app/Http/Requests/PayInvoiceCashRequest.php)).
- Bukti transfer saat ini hanya ada di **setoran** (`CashDeposit.proof_path`, disk privat), bukan di pembayaran pelanggan.
- Query mentah yang juga menghitung "dipegang collector" dan perlu ikut disesuaikan: [PaymentMonitorService.php:44](app/Services/PaymentMonitorService.php#L44), [DashboardController.php:160](app/Http/Controllers/DashboardController.php#L160), [CollectorController.php:70](app/Http/Controllers/Billing/CollectorController.php#L70), `FinanceSummaryService`.

---

## Fase 0: Keputusan (sudah diputuskan, tidak perlu tanya Alfan)

Dipilih berdasarkan praktik umum untuk kasus uang masuk lewat pihak ketiga: catat fakta di tiap transaksi, jangan menebak dari profil orang.

- [x] **Sumber kebenaran = tiap pembayaran, bukan profil collector.** `payments.held_by` menentukan uang ada di mana. Flag `users.uses_admin_account` hanya **default** yang mengisi form otomatis (collector yang selalu pakai rekening admin tidak perlu memilih tiap kali) dan bisa diubah per pembayaran. Kasus Rejosari (transfer ke rekening ibu Alfan) tertangani tanpa aturan khusus.
- [x] **Data rekening = teks bebas per pembayaran** (bank, nomor, nama pemilik), tanpa tabel rekening. Nama pemilik jadi alias, sesuai usul di chat. Tabel rekening resmi ditunda sampai benar-benar perlu (mis. payment gateway).
- [x] **Bukti transfer wajib** untuk semua transfer. Tanpa bukti, pembayaran transfer ditolak. Bukti disimpan di disk privat dan hanya bisa dilihat collector pemilik dan admin.
- [x] **Pembayaran "Di admin" tidak otomatis dianggap terverifikasi.** Admin tetap bisa mencocokkan bukti dengan mutasi bank. Verifikasi ini ditunda dan bukan bagian dari fase ini.
- [x] **Pembayaran lama** tidak diubah: semuanya `held_by = collector`.
- [x] **Komisi** tidak bergantung pada `held_by`.

---

## Fase 1: Skema database (Opus 5.5)

Satu migration baru di `payments` (buat dengan `php artisan make:migration`):

- [ ] `held_by` string, default `collector`, isi `collector` atau `admin`. Hanya bermakna untuk cash dan transfer.
- [ ] `transfer_bank` string nullable (nama/kode bank).
- [ ] `transfer_account_number` string nullable.
- [ ] `transfer_account_name` string nullable (nama pemilik rekening, ini yang jadi alias).
- [ ] `transfer_proof_path` string nullable (disk privat, pola sama dengan `CashDeposit::PROOF_DISK`).
- [ ] Kolom `uses_admin_account` boolean default false di tabel `users` (atau tabel profil collector kalau sudah ada, cek dulu).
- [ ] Tambah kolom ke `#[Fillable]` di [Payment.php](app/Models/Payment.php) dan [User.php](app/Models/User.php); update factory (state `transferToAdmin`, `transferToCollector`).
- [ ] Backfill: semua pembayaran lama `held_by = collector`. Pembayaran transfer lama yang `collector_id` null (dari `markPaid`) tidak masuk saldo karena scope tetap mensyaratkan `collector_id`.

## Fase 2: Logika "uang ada di mana" (Opus 5.5)

- [ ] Ubah scope `undepositedCash` di [Payment.php](app/Models/Payment.php): pembayaran dihitung dipegang collector hanya kalau `method = cash`, atau `method = transfer` **dan** `held_by = collector`. Transfer dengan `held_by = admin` tidak masuk saldo, tidak bisa dimasukkan ke setoran.
- [ ] Samakan query mentah di `PaymentMonitorService`, `DashboardController`, `CollectorController`, `FinanceSummaryService` (cari `HELD_METHODS` dan `('cash', 'transfer')`). Sebaiknya jadikan satu sumber (scope atau konstanta) supaya tidak ada angka yang berbeda antar halaman.
- [ ] `BillingService::payCash()` dan `payCashBatch()`: terima atribut baru (`held_by`, bank, nomor, nama, bukti). Aturan: kalau `method = cash`, paksa `held_by = collector` dan abaikan field rekening. Kalau `method = transfer`, field rekening dan bukti wajib.
- [ ] `held_by` default diambil dari `uses_admin_account` milik collector, tapi nilai dari form yang menang.
- [ ] Komisi **tidak berubah**: tetap dibuat saat invoice lunas lewat `settleIfCovered()`, tidak peduli uangnya di mana. Tambah test yang membuktikan ini.
- [ ] Pastikan pembatalan pembayaran ([PaymentCancellationService.php](app/Services/PaymentCancellationService.php)) dan edit pembayaran (`UpdatePaymentRequest`) tetap benar untuk transfer ke admin: tidak mengutak-atik setoran, dan bukti ikut terhapus kalau pembayaran dibatalkan.

## Fase 3: Form input pembayaran (Sonnet 5.5)

- [ ] [PayInvoiceCashRequest.php](app/Http/Requests/PayInvoiceCashRequest.php): tambah rule `held_by` (`in:collector,admin`), `transfer_bank`, `transfer_account_number`, `transfer_account_name`, `proof` (image, max 5 MB). Semuanya `required_if:method,transfer`. Pesan error berbahasa Indonesia seperti request setoran.
- [ ] [InvoiceController.php](app/Http/Controllers/Billing/InvoiceController.php): simpan file bukti ke disk privat, kirim ke service, hapus file kalau transaksi gagal (ikuti pola `CashDepositService::submit`).
- [ ] UI collector (cari halaman yang memanggil route pay-cash lewat Wayfinder): kalau metode Transfer dipilih, tampilkan
  - pilihan **Rekening tujuan**: "Rekening saya" / "Rekening admin", default sesuai penanda collector;
  - bank, nomor rekening, nama pemilik;
  - unggah bukti transfer.
- [ ] Jalankan `wayfinder:generate` kalau route berubah.
- [ ] Route baru untuk melihat bukti pembayaran (mirip `collector.deposits.proof`), hanya untuk collector pemilik dan yang punya izin verifikasi.

## Fase 4: Penanda di halaman collector dan tampilan status (Sonnet 5.5, label oleh Haiku 5.5)

- [ ] Halaman Collector: toggle "Pakai rekening admin" per collector, dengan izin khusus di `PermissionCatalog` (ikuti pola izin yang ada).
- [ ] Badge status di daftar pembayaran, detail invoice, dan riwayat pembayaran: **Di collector** / **Di admin** / **Sudah disetor**. Nama pemilik rekening ditampilkan di detail.
- [ ] Halaman Rekap & Setoran: collector dengan `uses_admin_account` menampilkan saldo "Rp0, transfer langsung ke admin". Transfer ke admin tidak muncul di daftar yang bisa dipilih untuk setoran.
- [ ] Admin bisa melihat bukti transfer pembayaran dan rekening yang dipakai (untuk cek silang dengan mutasi bank).

## Fase 5: Test (Opus 5.5 untuk angka uang, Sonnet 5.5 untuk sisanya)

Buat dengan `php artisan make:test --pest`. Pakai factory, jangan tinker.

- [ ] Cash: masuk saldo collector, bisa disetor (perilaku lama tidak berubah).
- [ ] Transfer `held_by = collector`: masuk saldo, bisa disetor.
- [ ] Transfer `held_by = admin`: **tidak** masuk saldo, tidak bisa dimasukkan ke setoran, dan `submit()` menolak ID pembayaran itu.
- [ ] Contoh hitungan: collector punya cash Rp100.000, transfer-collector Rp150.000, transfer-admin Rp200.000. Saldo harus Rp250.000; komisi tetap dihitung dari ketiga invoice.
- [ ] Validasi: transfer tanpa bukti atau tanpa rekening ditolak; cash dengan field rekening diabaikan.
- [ ] Angka "dipegang collector" sama di `PaymentMonitorService`, dashboard, dan halaman Collector.
- [ ] Pembatalan pembayaran transfer-admin menghapus bukti dan tidak menyentuh setoran.
- [ ] Hak akses: collector lain tidak bisa melihat bukti milik collector lain.

## Fase 6: Rilis

- [ ] Repo ini = production: jalankan test dengan bypass config/route cache, bukan perintah polos.
- [ ] Migration aditif dan aman dijalankan di data yang ada (semua kolom baru nullable atau punya default).
- [ ] Setelah rilis, minta Alfan tandai collector mana yang pakai rekening admin (3 collector transfer langsung ke admin, 2 collector kumpulkan dulu).
- [ ] Kalau payment gateway nanti jadi, tambahkan `method = midtrans` ke aturan yang sama: uang di gateway = "Di admin", tidak ada setoran.

---

## Status pengerjaan (2 Des 2026)

Selesai: Fase 1 (migration `2026_12_02_124409_add_transfer_destination_to_payments_table.php`), Fase 2 (scope `undepositedCash`, `PaymentMonitorService`, rekap collector, hapus bukti saat pembayaran dihapus, edit `held_by` oleh admin), Fase 3 (request, controller, dialog `PayCashDialog.vue`, route `billing.payments.proof`), Fase 4 (toggle di Pengguna, badge "Di admin" dan tautan bukti di halaman Pembayaran), Fase 5 (`tests/Feature/Billing/TransferDestinationTest.php` dan `InvoicePaymentTest.php`).

**Belum dijalankan di production:** migration. Sampai `db:backup` + `migrate --force` (lalu `route:cache` dan `npm run build`) dijalankan, halaman yang memakai kolom `held_by` akan error.

Form Edit Pembayaran admin sekarang punya pilihan rekening tujuan (dikunci kalau sudah disetor). Belum dikerjakan: teks khusus "Rp0, transfer langsung ke admin" di Rekap & Setoran, dan penandaan collector yang pakai rekening admin setelah rilis.

---

## Fase 7: Rekening tersimpan, tinggal pilih (permintaan Alfan 2 Des 2026, selesai kecuali halaman kelola rekening)

Keputusan Fase 0 ("teks bebas per pembayaran") diganti: mengetik bank, nomor, dan nama tiap pembayaran melelahkan dan rawan typo. Praktik terbaik: simpan rekening sekali, lalu pilih.

- [ ] Tabel `payment_accounts`: `bank`, `account_number`, `account_name`, `owner_type` (`admin` atau `collector`), `user_id` nullable (pemilik, untuk rekening collector), `is_active`. Pembayaran menyimpan `payment_account_id` **dan** salinan bank/nomor/nama (kolom `transfer_*` yang sudah ada tetap), supaya riwayat tidak berubah kalau rekening diedit atau dihapus.
- [ ] Rekening **admin** dikelola admin (satu halaman kecil, izin baru di `PermissionCatalog`). Rekening **collector** dibuat collector sendiri atau admin; kasus Rejosari (rekening ibu Alfan) cukup jadi satu rekening admin dengan nama "Ibu Alfan".
- [ ] Dialog Catat Pembayaran: pilihan "Rekening tujuan" jadi dropdown rekening tersimpan, dikelompokkan Rekening admin dan Rekening saya, plus opsi "Rekening baru" yang menyimpan sekaligus. `held_by` otomatis mengikuti pemilik rekening yang dipilih, jadi collector tidak memilih dua kali.
- [ ] Rekening default per collector (menggantikan flag `uses_admin_account` bila cocok): terpilih otomatis, tinggal ganti kalau berbeda.
- [ ] Validasi: rekening harus aktif dan milik admin atau collector yang sedang mencatat; bukti transfer tetap wajib.
- [ ] Test: pilih rekening tersimpan mengisi salinan, edit rekening tidak mengubah pembayaran lama, collector tidak bisa memakai rekening collector lain.

Status Fase 7: tabel `payment_accounts`, kolom `payments.payment_account_id`, dropdown rekening di dialog pembayaran (pilihan awal = rekening terakhir dipakai, atau rekening admin pertama untuk collector berflag), dan "Rekening baru" yang tersimpan otomatis sudah jadi. Rekening admin hanya bisa ditambah user dengan izin `payments.update`. **Belum ada** halaman untuk mengedit/menonaktifkan rekening; sementara lewat database.
