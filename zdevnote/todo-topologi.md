# TODO Topologi Jaringan

Halaman: `/adminstb/network/topology` ([Topology.vue](resources/js/pages/network/Topology.vue), [splitterChain.ts](resources/js/lib/splitterChain.ts))

## Pembagian model AI

| Model | Dipakai untuk |
| --- | --- |
| **Haiku 5.5** | Perubahan kecil dan mekanis: label, satuan, teks, link. Risiko rendah. |
| **Sonnet 5.5** | Fitur UI biasa: komponen Vue, dialog, pencarian, navigasi diagram. |
| **Opus 5.5** | Perubahan logika inti: model perhitungan redaman (frontend + backend harus sama), skema database baru, fitur yang menyentuh banyak file. |

Aturan umum tiap fase: tulis atau perbarui test Pest, jalankan `php artisan test --compact` untuk file terkait, lalu `vendor/bin/pint --dirty --format agent`.

---

## Fase 1: Perbaikan cepat (Haiku 5.5)

Tidak bergantung pada fase lain. Hasilnya langsung terasa oleh user.

- [x] Dropdown "Disambung dari" menabrak kolom sebelah (sudah diperbaiki, `min-w-0`)
- [x] Ganti "Input Laser" / "Output Laser" jadi "Power Masuk" / "Power Keluar" dan tampilkan satuan `dBm` (form, panel detail, `SplitterChainView`) — sudah di `TopologyTest.vue`; `SplitterChainView` tidak punya label ini, dan `odcs/Index.vue` + `odps/Index.vue` masih memakai label lama
- [x] Ganti label "Next ODP" jadi "Power ke ODP berikutnya (dBm)" — sudah di `TopologyTest.vue` (lihat catatan di atas)
- [x] Node nonaktif diberi badge "Nonaktif", jangan cuma transparan
- [x] Klik kanan client: ganti teks "dikelola dari halaman Data Client" dengan link langsung ke halaman edit client tersebut (pakai Wayfinder) — `clients/Index.vue` sekarang membaca `?edit=<id>` dan langsung membuka dialog edit
- [x] Tampilkan legenda warna splitter (biru/kuning/coret) sejak awal, jangan baru muncul setelah splitter ditambah

## Fase 2: Model perhitungan redaman yang realistis (Opus 5.5)

Harus selesai sebelum Fase 3, karena warna status bergantung pada angka yang benar.

- [x] Tambah rugi konektor (default sekitar 0.3 dB per titik) dan rugi splice (default sekitar 0.1 dB per titik) ke `SplitterLossConfig`
- [x] Nilai default bisa diatur dari config/settings, bukan hardcode — `config/pon.php` (`connector_loss_db`, `splice_loss_db`, `box_*_count`, `client_*_count`)
- [x] Opsional per node: jumlah konektor/splice (default 2 konektor + 1 splice per box; drop client 2 konektor) — kolom `connector_count` / `splice_count` di `odcs` & `odps`
- [x] Pastikan perhitungan di backend (`output_db`, `next_db`) dan di `splitterChain.ts` memakai rumus yang sama — `PonCascadeService::boxInputDb()` ↔ `boxInputDb()`
- [x] Test unit untuk perhitungan: splitter saja, splitter + kabel, splitter + kabel + konektor + splice, rantai bertingkat — `tests/Feature/Network/JointLossTest.php`
- [x] Jalankan `php artisan pon:recalculate` supaya nilai dBm yang sudah tersimpan ikut model baru

## Fase 3: Warna status dan peringatan (Sonnet 5.5)

Butuh Fase 2.

- [x] Ambang batas redaman di config: baik (≥ -24 dBm), waspada (-24 s/d -27 dBm), buruk (< -27 dBm) atau terlalu kuat (> -8 dBm) — `config/pon.php` `power_thresholds`, `PonCalculator::powerStatus()` ↔ `powerStatus()` di `splitterChain.ts` (ODC tidak dicek "terlalu kuat")
- [x] Badge dBm di node berwarna hijau/kuning/merah sesuai ambang (client memakai `final_power_db` dari port-nya)
- [x] Garis antar node ikut berwarna sesuai status node tujuan (abu-abu putus-putus kalau belum ada angka)
- [x] Ringkasan di atas diagram: jumlah node/client berstatus buruk, dan klik untuk langsung menyorot node tersebut (klik lagi untuk node berikutnya)
- [x] Peringatan di form tambah/edit kalau hasil simulasi melewati batas — form ODC/ODP dan form sambungan client (perkiraan daya di client)
- [x] Legenda ambang batas di samping legenda tipe node — test: `tests/Feature/Network/PowerStatusTest.php`

## Fase 4: Navigasi diagram (Sonnet 5.5)

Tidak bergantung pada Fase 2–3, jadi bisa dikerjakan paralel.

- [x] Kotak pencarian node (nama/kode), lalu pan dan zoom ke node yang dipilih (Enter = hasil pertama)
- [x] Tombol "fit to screen"
- [x] Tombol "rapikan layout" (reset posisi ke layout otomatis) — `DELETE topology-test/positions` (`TopologyPositionController::reset`), pakai dialog konfirmasi
- [x] Undo geser posisi (sampai 20 langkah, tombol + Ctrl+Z)
- [x] Aksi tambah/edit/hapus juga tersedia lewat tombol di panel detail (client: tombol "Edit di Data Client"), supaya bisa dipakai di HP/tablet tanpa klik kanan
- [x] Ganti `confirm()` hapus node dengan dialog yang menyebutkan jumlah ODC/ODP/client di bawahnya; tombol Hapus dimatikan kalau server pasti menolak (masih ada ODC/ODP/client), plus dampak hapus ODP (ODP turunan naik ke ODC, data port ikut terhapus)

## Fase 5: Form tambah ODC/ODP yang lebih ringan (Sonnet 5.5)

Lebih baik setelah Fase 1 (label sudah rapi).

- [x] Preset sekali klik: "ODP 1:8", "ODP 1:16", "ODC 1:4 → 1:8" (1:4 lalu 4× 1:8 = 32 port), "Tap 20:80 → 1:8" — `SPLITTER_PRESETS` di `splitterChain.ts`, test validasi di `SplitterCascadeTest.php`
- [x] Mode sederhana (pilih preset) dan mode lanjutan (rantai splitter manual seperti sekarang); form edit otomatis buka mode lanjutan kalau susunan tidak cocok dengan preset
- [x] Persingkat teks opsi "Disambung dari" (mis. "Otomatis" saja, nama induk dipindah ke keterangan di bawah)

## Fase 6: Data ukur lapangan dan simulasi client (Opus 5.5)

Butuh Fase 2 dan 3. Ada perubahan skema database, jadi minta persetujuan dulu sebelum membuat migration.

- [x] Tabel/kolom untuk hasil ukur OPM per node dan per port client (nilai dBm, tanggal, teknisi) — tabel riwayat `power_measurements` (polimorfik `odc`/`odp`/`odp_port`, plus panjang gelombang & catatan), model `PowerMeasurement`, endpoint simpan/hapus di `PowerMeasurementController`
- [x] Tampilkan "Simulasi vs Ukur" di panel detail, dengan selisih yang disorot kalau lebih dari sekitar 2 dB — `MeasurementPanel.vue`, toleransi di `config/pon.php` `measurement_tolerance_db`; ODC/ODP dibandingkan dengan Power Keluar, port dengan daya di client
- [x] Simulasi "pasang client di port X": pilih ODP dan port kosong, isi panjang kabel drop, lalu tampilkan perkiraan power di ONT beserta status warnanya, tanpa menyimpan data — `ClientSimulationController` + `ClientSimulationDialog.vue`, rumus sama dengan `PonCascadeService::clientPower()`
- [x] Test feature untuk penyimpanan hasil ukur dan endpoint simulasi — `PowerMeasurementTest.php`, `ClientSimulationTest.php`

## Fase 7: Rilis (Haiku 5.5)

Terakhir, setelah semua fase stabil.

- [x] Ganti nama route/URL dan judul halaman dari `topology-test` jadi `topology` (cek semua link, menu sidebar, dan test yang memakai route lama)
- [x] Hapus halaman/route lama kalau ada duplikat
- [x] Jalankan `npm run build` dan seluruh test terkait network

---

## Urutan pengerjaan

```
Fase 1 (Haiku) ──┐
                 ├─> Fase 5 (Sonnet)
Fase 2 (Opus) ───┼─> Fase 3 (Sonnet) ──> Fase 6 (Opus) ──> Fase 7 (Haiku)
Fase 4 (Sonnet) ─┘   (paralel, kapan saja sebelum Fase 7)
```

1. Fase 1: perbaikan cepat
2. Fase 2: model redaman
3. Fase 3: warna status (Fase 4 boleh jalan paralel)
4. Fase 4: navigasi
5. Fase 5: preset form
6. Fase 6: data ukur dan simulasi client
7. Fase 7: rilis
