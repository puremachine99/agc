<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Validation Language Lines (Bahasa Indonesia)
    |--------------------------------------------------------------------------
    |
    | Pesan validasi yang tampil ke staf. Aturan yang tidak ada di sini jatuh
    | ke bahasa cadangan (en).
    |
    */

    'accepted' => ':attribute harus disetujui.',
    'after' => ':attribute harus tanggal setelah :date.',
    'after_or_equal' => ':attribute harus tanggal setelah atau sama dengan :date.',
    'array' => ':attribute harus berupa daftar.',
    'before' => ':attribute harus tanggal sebelum :date.',
    'before_or_equal' => ':attribute harus tanggal sebelum atau sama dengan :date.',
    'between' => [
        'array' => ':attribute harus berisi :min sampai :max item.',
        'file' => ':attribute harus berukuran :min sampai :max kilobyte.',
        'numeric' => ':attribute harus di antara :min dan :max.',
        'string' => ':attribute harus :min sampai :max karakter.',
    ],
    'boolean' => ':attribute harus ya atau tidak.',
    'confirmed' => 'Konfirmasi :attribute tidak cocok.',
    'current_password' => 'Password salah.',
    'date' => ':attribute bukan tanggal yang valid.',
    'different' => ':attribute dan :other harus berbeda.',
    'digits' => ':attribute harus :digits digit.',
    'digits_between' => ':attribute harus :min sampai :max digit.',
    'email' => ':attribute harus alamat email yang valid.',
    'exists' => ':attribute yang dipilih tidak ditemukan.',
    'file' => ':attribute harus berupa file.',
    'gt' => [
        'numeric' => ':attribute harus lebih besar dari :value.',
    ],
    'gte' => [
        'numeric' => ':attribute harus lebih besar atau sama dengan :value.',
    ],
    'image' => ':attribute harus berupa gambar (foto).',
    'in' => ':attribute yang dipilih tidak valid.',
    'integer' => ':attribute harus bilangan bulat.',
    'ip' => ':attribute harus alamat IP yang valid.',
    'lt' => [
        'numeric' => ':attribute harus lebih kecil dari :value.',
    ],
    'lte' => [
        'numeric' => ':attribute harus lebih kecil atau sama dengan :value.',
    ],
    'max' => [
        'array' => ':attribute maksimal :max item.',
        'file' => ':attribute maksimal :max kilobyte.',
        'numeric' => ':attribute maksimal :max.',
        'string' => ':attribute maksimal :max karakter.',
    ],
    'mimes' => ':attribute harus file bertipe: :values.',
    'min' => [
        'array' => ':attribute minimal :min item.',
        'file' => ':attribute minimal :min kilobyte.',
        'numeric' => ':attribute minimal :min.',
        'string' => ':attribute minimal :min karakter.',
    ],
    'numeric' => ':attribute harus berupa angka.',
    'password' => [
        'letters' => ':attribute harus mengandung minimal satu huruf.',
        'mixed' => ':attribute harus mengandung huruf besar dan huruf kecil.',
        'numbers' => ':attribute harus mengandung minimal satu angka.',
        'symbols' => ':attribute harus mengandung minimal satu simbol.',
        'uncompromised' => ':attribute ini pernah bocor di internet. Gunakan password lain.',
    ],
    'present' => ':attribute harus ada.',
    'prohibited' => ':attribute tidak boleh diisi.',
    'regex' => 'Format :attribute tidak valid.',
    'required' => ':attribute wajib diisi.',
    'required_if' => ':attribute wajib diisi bila :other adalah :value.',
    'required_unless' => ':attribute wajib diisi.',
    'required_with' => ':attribute wajib diisi bila :values diisi.',
    'required_without' => ':attribute wajib diisi bila :values kosong.',
    'same' => ':attribute dan :other harus sama.',
    'size' => [
        'array' => ':attribute harus berisi :size item.',
        'file' => ':attribute harus berukuran :size kilobyte.',
        'numeric' => ':attribute harus :size.',
        'string' => ':attribute harus :size karakter.',
    ],
    'string' => ':attribute harus berupa teks.',
    'unique' => ':attribute sudah dipakai.',
    'uploaded' => ':attribute gagal diunggah (kemungkinan file terlalu besar).',
    'url' => ':attribute harus URL yang valid.',

    /*
    |--------------------------------------------------------------------------
    | Custom Validation Attributes
    |--------------------------------------------------------------------------
    |
    | Nama kolom database diganti dengan label yang dipakai di layar.
    |
    */

    'attributes' => [
        'name' => 'Nama',
        'phone' => 'No. HP',
        'email' => 'Email',
        'login' => 'Email / No. HP',
        'password' => 'Password',
        'current_password' => 'Password saat ini',
        'address' => 'Alamat',
        'district' => 'Kecamatan',
        'city' => 'Kota/Kabupaten',
        'province' => 'Provinsi',
        'latitude' => 'Titik lokasi (latitude)',
        'longitude' => 'Titik lokasi (longitude)',
        'joined_at' => 'Tgl. Pasang',
        'sales_id' => 'Sales',
        'package_id' => 'Paket',
        'odp_id' => 'ODP',
        'odc_id' => 'ODC',
        'olt_id' => 'OLT',
        'port_number' => 'Port',
        'router_ip' => 'IP Router',
        'modem_sn' => 'SN Modem',
        'status' => 'Status',
        'billing_due_day' => 'Tgl. Jatuh Tempo',
        'cable_used_m' => 'Kabel terpakai',
        'planned_cable_m' => 'Kabel dibawa',
        'power_redaman' => 'Redaman',
        'foto' => 'Foto',
        'fotos' => 'Foto',
        'fotos.*' => 'Foto',
        'client_id' => 'Client',
        'teknisi_id' => 'Teknisi',
        'partner_teknisi_id' => 'Teknisi pendamping',
        'type' => 'Jenis',
        'scheduled_at' => 'Jadwal',
        'notes' => 'Catatan',
        'items' => 'Item',
        'items.*.damage_item_id' => 'Kerusakan',
        'items.*.amount' => 'Jumlah bayar',
        'price' => 'Harga',
        'speed_mbps' => 'Kecepatan',
        'cost' => 'Biaya',
        'is_active' => 'Status',
        'description' => 'Deskripsi',
        'code' => 'Kode',
        'capacity_ports' => 'Kapasitas port',
        'splitter_ratio' => 'Rasio splitter',
        'amount' => 'Jumlah',
        'category' => 'Kategori',
        'spent_at' => 'Tanggal',
        'subject' => 'Judul',
        'message' => 'Pesan',
        'roles' => 'Peran',
    ],

];
