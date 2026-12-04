# Knowledge Base: FTTH (Fiber To The Home) dan Perhitungannya

> Dokumen referensi teknis untuk skill set AI — mencakup konsep dasar, arsitektur, komponen, standar redaman, dan rumus-rumus perhitungan link budget FTTH.

---

## 1. Definisi & Konsep Dasar

**FTTH (Fiber To The Home)** adalah arsitektur jaringan akses yang menghantarkan kabel serat optik langsung sampai ke rumah/lokasi pelanggan (customer premises), menggantikan kabel tembaga (copper) pada segmen terakhir jaringan.

Teknologi FTTH umumnya berbasis **PON (Passive Optical Network)**, di mana satu serat optik dari sisi provider dibagi (split) menjadi banyak jalur menggunakan perangkat pasif (splitter) tanpa catu daya listrik di sepanjang jalur distribusi.

### Jenis-jenis PON
| Teknologi | Downstream | Upstream | Split Ratio Umum |
|---|---|---|---|
| GPON (ITU-T G.984) | 2.5 Gbps | 1.25 Gbps | 1:32, 1:64, 1:128 |
| EPON (IEEE 802.3ah) | 1.25 Gbps | 1.25 Gbps | 1:32, 1:64 |
| XG-PON (G.987) | 10 Gbps | 2.5 Gbps | 1:64, 1:128 |
| XGS-PON (G.9807.1) | 10 Gbps | 10 Gbps | 1:64, 1:128 |
| 10G-EPON | 10 Gbps | 10 Gbps | 1:64 |

---

## 2. Arsitektur & Komponen Jaringan FTTH

Urutan topologi umum (dari sisi provider ke pelanggan):

```
OLT (Central Office) → Feeder Cable → ODC → Distribution Cable → ODP → Drop Cable → OTP/Roset → ONT/ONU (Pelanggan)
```

| Komponen | Fungsi |
|---|---|
| **OLT** (Optical Line Terminal) | Perangkat aktif di sisi provider, sumber sinyal optik & mengelola PON |
| **ODF** (Optical Distribution Frame) | Terminasi kabel di ruang OLT/STO |
| **Feeder Cable** | Kabel utama dari OLT menuju ODC, biasanya kapasitas besar (48–288 core) |
| **ODC** (Optical Distribution Cabinet) | Lokasi splitter tahap 1 (biasanya 1:4 atau 1:8) |
| **Distribution Cable** | Kabel dari ODC ke ODP |
| **ODP** (Optical Distribution Point) | Lokasi splitter tahap 2 (biasanya 1:8 atau 1:16), titik terdekat ke pelanggan |
| **Drop Cable** | Kabel dari ODP langsung ke rumah pelanggan |
| **OTP/Roset** | Titik terminasi optik di dalam rumah pelanggan |
| **ONT/ONU** (Optical Network Terminal/Unit) | Perangkat aktif di sisi pelanggan, konversi sinyal optik ke elektrik |

### Skema Splitting Bertingkat (Cascaded)
Umumnya menggunakan **two-stage splitting**, contoh: 1:4 (di ODC) × 1:8 (di ODP) = total rasio **1:32**.

---

## 3. Parameter Dasar Perhitungan

| Parameter | Nilai Umum |
|---|---|
| Redaman fiber single-mode (G.652D) @1310nm | 0.35 dB/km |
| Redaman fiber single-mode (G.652D) @1490/1550nm | 0.20–0.25 dB/km |
| Redaman sambungan (splice) | 0.1 dB per titik |
| Redaman konektor (connector) | 0.25–0.5 dB per konektor |
| Redaman splitter 1:2 | ± 3.5 dB |
| Redaman splitter 1:4 | ± 7.0 dB |
| Redaman splitter 1:8 | ± 10.5 dB |
| Redaman splitter 1:16 | ± 13.5 dB |
| Redaman splitter 1:32 | ± 17.5 dB |
| Redaman splitter 1:64 | ± 20.5 dB |
| Margin keamanan (safety margin) | 1–3 dB |

---

## 4. Rumus Power Link Budget (PLB)

**Power Link Budget** adalah selisih antara daya pancar (Tx) dan sensitivitas penerima (Rx), digunakan untuk memastikan sinyal masih dapat diterima dengan baik setelah melewati seluruh redaman jalur.

### 4.1 Rumus Total Redaman (Total Loss)

```
Total Loss (dB) = (L_fiber × A_fiber) + (N_splice × A_splice)
                  + (N_connector × A_connector) + Loss_splitter
```

Keterangan:
- `L_fiber` = panjang total kabel fiber (km)
- `A_fiber` = redaman fiber per km (dB/km)
- `N_splice` = jumlah titik sambungan
- `A_splice` = redaman per sambungan (dB)
- `N_connector` = jumlah konektor
- `A_connector` = redaman per konektor (dB)
- `Loss_splitter` = total redaman splitter (dB)

### 4.2 Rumus Link Power Budget

```
PLB (dB) = Tx_power − Rx_sensitivity
```

- `Tx_power` = daya pancar OLT/ONT (dBm), umumnya +1.5 s/d +5 dBm (GPON OLT)
- `Rx_sensitivity` = sensitivitas minimum penerima (dBm), umumnya −28 dBm

### 4.3 Kriteria Kelayakan Jalur

```
Jalur LAYAK jika:  Total Loss + Safety Margin  ≤  PLB
```

Jika tidak terpenuhi, redaman harus dikurangi (perpendek jalur, kurangi sambungan, atau turunkan rasio split).

### 4.4 Rumus Perkiraan Daya Terima (Rx Level)

```
Rx_level (dBm) = Tx_power (dBm) − Total Loss (dB)
```

Rx_level ini kemudian dibandingkan dengan rentang sensitivitas penerima (biasanya −8 dBm s/d −28 dBm untuk GPON ONT).

---

## 5. Contoh Perhitungan

**Kasus:** OLT dengan Tx +3 dBm, ONT dengan Rx sensitivity −28 dBm, jarak OLT–ODC–ODP–ONT total 15 km, splitter 1:4 di ODC dan 1:8 di ODP, 6 titik sambungan, 4 konektor.

**Langkah 1 — Redaman fiber:**
```
15 km × 0.35 dB/km = 5.25 dB
```

**Langkah 2 — Redaman sambungan:**
```
6 × 0.1 dB = 0.6 dB
```

**Langkah 3 — Redaman konektor:**
```
4 × 0.5 dB = 2.0 dB
```

**Langkah 4 — Redaman splitter (1:4 + 1:8):**
```
7.0 dB + 10.5 dB = 17.5 dB
```

**Langkah 5 — Total Loss:**
```
5.25 + 0.6 + 2.0 + 17.5 = 25.35 dB
```

**Langkah 6 — Rx Level:**
```
+3 dBm − 25.35 dB = −22.35 dBm
```

**Kesimpulan:** −22.35 dBm masih berada di atas ambang sensitivitas ONT (−28 dBm), dengan margin sisa **5.65 dB** → jalur **LAYAK** dan sehat.

---

## 6. Rumus Jarak Maksimum

Untuk mencari jarak maksimum fiber yang masih diizinkan dengan konfigurasi split tertentu:

```
L_max (km) = (PLB − Loss_splitter − Loss_splice − Loss_connector − Safety_margin) / A_fiber
```

**Contoh:** PLB = 28 dB (3 dBm − (−25 dBm)), splitter 1:32 = 17.5 dB, splice+connector = 2 dB, margin = 3 dB, A_fiber = 0.35 dB/km:

```
L_max = (28 − 17.5 − 2 − 3) / 0.35
L_max = 5.5 / 0.35
L_max ≈ 15.7 km
```

---

## 7. Perhitungan Rasio Split & Jumlah Pelanggan

```
Total Port Pelanggan = Split_ratio_tahap1 × Split_ratio_tahap2
```

Contoh: 1 OLT PON port dengan split 1:4 (ODC) → 1:8 (ODP):
```
Total pelanggan per PON port = 4 × 8 = 32 pelanggan
```

**Perhitungan kapasitas OLT:**
```
Total pelanggan per OLT = Jumlah PON port × Split ratio per port
```

Contoh: OLT dengan 16 PON port, tiap port split 1:64:
```
16 × 64 = 1.024 pelanggan
```

---

## 8. Perhitungan Bandwidth per Pelanggan (Oversubscription)

```
Bandwidth per pelanggan (rata-rata) = Bandwidth PON port / Jumlah pelanggan aktif
```

Contoh: GPON downstream 2.5 Gbps dibagi 32 pelanggan:
```
2.500 Mbps / 32 ≈ 78 Mbps per pelanggan (shared, best-effort)
```

> Catatan: dalam praktiknya digunakan **rasio oversubscription** (mis. 1:20 atau 1:50) karena tidak semua pelanggan aktif bersamaan pada kapasitas puncak.

---

## 9. Standar Level Redaman untuk Troubleshooting

| Rx Level (dBm) | Status |
|---|---|
| −8 s/d −20 dBm | Sangat baik (optimal) |
| −21 s/d −25 dBm | Baik (normal) |
| −26 s/d −27 dBm | Perlu diwaspadai, mendekati ambang |
| −28 dBm ke bawah (LOS) | Buruk/putus — perlu pengecekan redaman |

**Rumus deteksi masalah:**
```
Selisih Loss = Loss_terukur − Loss_teoritis
```
Jika selisih > 3 dB, kemungkinan ada masalah fisik (bending, konektor kotor, splice buruk, kabel putus sebagian).

---

## 10. Ringkasan Rumus Cepat (Quick Reference)

```
1. Total Loss   = (Panjang × redaman/km) + (jml splice × 0.1dB)
                  + (jml konektor × 0.5dB) + redaman splitter

2. Rx Level     = Tx Power − Total Loss

3. Link Budget  = Tx Power − Rx Sensitivity

4. Jarak Max    = (Link Budget − Loss non-fiber − Margin) / redaman per km

5. Total Port   = Split tahap 1 × Split tahap 2

6. BW/pelanggan = BW PON Port / Jumlah pelanggan aktif
```

---

## 11. Istilah Penting Tambahan

- **dBm**: satuan daya optik absolut (referensi 1 mW)
- **dB**: satuan redaman/loss relatif (tidak menyatakan nilai absolut)
- **LOS (Loss of Signal)**: kondisi sinyal hilang total
- **Insertion Loss**: total redaman yang terjadi saat sinyal melewati suatu komponen
- **Return Loss**: rasio daya yang dipantulkan kembali dibanding daya yang dikirim (semakin besar nilainya semakin baik)
- **ORL (Optical Return Loss)**: idealnya > 32 dB untuk mencegah gangguan sinyal balik

---

*Dokumen ini dapat digunakan sebagai basis pengetahuan (knowledge base) untuk skill AI dalam menjawab pertanyaan teknis seputar desain, instalasi, dan troubleshooting jaringan FTTH berbasis PON.*