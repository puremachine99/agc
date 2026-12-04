<?php

namespace App\Services\Authorization;

/**
 * Every permission the app knows about, grouped by menu section and page.
 *
 * Each page ("module") lists the actions that can be granted on it. When a
 * module has a `<module>.view` permission, it is the gate to the page itself
 * and every other action of that module depends on it: granting any action
 * also grants the view permission (see {@see normalize()}).
 *
 * Adding a feature = add its permission here, then guard the route with
 * `->can('<permission>')` and hide its UI with `can('<permission>')`.
 */
class PermissionCatalog
{
    /**
     * @var list<array{key: string, label: string, modules: list<array{key: string, label: string, description: string, permissions: array<string, array{label: string, description?: string}>}>}>
     */
    public const GROUPS = [
        [
            'key' => 'umum',
            'label' => 'Umum',
            'modules' => [
                [
                    'key' => 'dashboard',
                    'label' => 'Dashboard',
                    'description' => 'Halaman Dashboard selalu bisa dibuka; bagian sales/teknisi/penagihan tampil sesuai profil user.',
                    'permissions' => [
                        'dashboard.business_summary' => ['label' => 'Lihat ringkasan bisnis', 'description' => 'Pendapatan, jumlah client, tunggakan, dan tren 12 bulan.'],
                    ],
                ],
                [
                    'key' => 'complaints',
                    'label' => 'Komplain',
                    'description' => 'Komplain dan gangguan dari client.',
                    'permissions' => [
                        'complaints.view' => ['label' => 'Buka halaman'],
                        'complaints.create' => ['label' => 'Catat komplain baru'],
                        'complaints.update_status' => ['label' => 'Ubah status komplain'],
                    ],
                ],
                [
                    'key' => 'collector',
                    'label' => 'Penagihan',
                    'description' => 'Tagih Pelanggan, Rekap, dan Setoran.',
                    'permissions' => [
                        'collector.view' => ['label' => 'Buka halaman Tagih Pelanggan', 'description' => 'Hanya tagihan dari rute milik user sendiri.'],
                        'collector.recap' => ['label' => 'Buka Rekap & Setoran'],
                        'collector.collect_cash' => ['label' => 'Terima pembayaran tunai / transfer ke rekening sendiri'],
                        'collector.submit_deposits' => ['label' => 'Setor uang ke kantor', 'description' => 'Menyetor uang yang dipegang (tunai & transfer client ke rekening sendiri) dengan bukti transfer, lalu menunggu verifikasi.'],
                        'collector.request_cancellation' => ['label' => 'Ajukan pembatalan pembayaran', 'description' => 'Minta admin membatalkan pembayaran yang dicatat sendiri karena salah input, dengan alasan (di halaman Setoran).'],
                        'collector.view_all' => ['label' => 'Lihat & tagih semua rute', 'description' => 'Tanpa ini, user hanya melihat rute yang ditugaskan kepadanya.'],
                        'collector.receive_deposits' => ['label' => 'Verifikasi & terima setoran collector', 'description' => 'Melihat saldo yang dipegang tiap collector, memeriksa bukti transfer, lalu menerima atau menolak setoran.'],
                    ],
                ],
            ],
        ],
        [
            'key' => 'keuangan',
            'label' => 'Keuangan',
            'modules' => [
                [
                    'key' => 'invoices',
                    'label' => 'Invoice',
                    'description' => 'Billing → Invoice.',
                    'permissions' => [
                        'invoices.view' => ['label' => 'Buka halaman'],
                        'invoices.pay_online' => ['label' => 'Buat link pembayaran online'],
                        'invoices.generate' => ['label' => 'Buat tagihan bulanan', 'description' => 'Membuat invoice bulan berjalan atau bulan depan untuk client aktif yang belum punya. Client yang sudah punya dilewati.'],
                        'invoices.change_package' => ['label' => 'Ganti paket client', 'description' => 'Wajib konfirmasi password.'],
                        'invoices.update' => ['label' => 'Ubah invoice', 'description' => 'Ubah jumlah dan jatuh tempo invoice yang belum lunas. Wajib konfirmasi password.'],
                        'invoices.mark_paid' => ['label' => 'Tandai lunas', 'description' => 'Lunasi invoice dari halaman Invoice (bisa banyak sekaligus); pembayarannya dibuat otomatis dan komisi sales ikut tercatat. Wajib konfirmasi password.'],
                        'invoices.delete' => ['label' => 'Hapus invoice', 'description' => 'Hanya invoice yang belum dibayar dan belum punya komisi. Wajib konfirmasi password. Hanya admin secara bawaan.'],
                    ],
                ],
                [
                    'key' => 'payments',
                    'label' => 'Pembayaran',
                    'description' => 'Billing → Pembayaran.',
                    'permissions' => [
                        'payments.view' => ['label' => 'Buka halaman'],
                        'payments.record_history' => ['label' => 'Input riwayat pembayaran client', 'description' => 'Catat pembayaran lama (cash/transfer) per bulan. Komisinya tercatat sebagai komisi data lama di Payroll Komisi.'],
                        'payments.update' => ['label' => 'Edit pembayaran', 'description' => 'Ubah nominal, metode, collector, tanggal & catatan pembayaran cash/transfer, juga yang sudah disetor; invoice, komisi & setoran ikut disesuaikan (minta password).'],
                        'payments.delete' => ['label' => 'Hapus pembayaran & proses pengajuan pembatalan', 'description' => 'Hapus pembayaran cash/transfer (juga yang sudah disetor), serta setujui/tolak pengajuan pembatalan dari kolektor & sales (minta password).'],
                    ],
                ],
                [
                    'key' => 'collector_lists',
                    'label' => 'Pembagian Rute',
                    'description' => 'Collector → Pembagian Rute (pembagian client ke collector).',
                    'permissions' => [
                        'collector_lists.view' => ['label' => 'Buka halaman'],
                        'collector_lists.create' => ['label' => 'Buat list'],
                        'collector_lists.update' => ['label' => 'Ubah list'],
                        'collector_lists.delete' => ['label' => 'Hapus list'],
                        'collector_lists.assign_clients' => ['label' => 'Tambah/keluarkan client dari list'],
                    ],
                ],
                [
                    'key' => 'finance',
                    'label' => 'Finance Dashboard',
                    'description' => 'Finance → Dashboard.',
                    'permissions' => [
                        'finance.view' => ['label' => 'Buka halaman'],
                    ],
                ],
                [
                    'key' => 'expenses',
                    'label' => 'Operasional',
                    'description' => 'Finance → Operasional (pengeluaran).',
                    'permissions' => [
                        'expenses.view' => ['label' => 'Buka halaman'],
                        'expenses.create' => ['label' => 'Catat pengeluaran'],
                        'expenses.update' => ['label' => 'Ubah pengeluaran'],
                        'expenses.delete' => ['label' => 'Hapus pengeluaran'],
                    ],
                ],
                [
                    'key' => 'reports',
                    'label' => 'Laporan',
                    'description' => 'Laporan komisi dan performa.',
                    'permissions' => [
                        'reports.view' => ['label' => 'Buka halaman'],
                    ],
                ],
            ],
        ],
        [
            'key' => 'sales',
            'label' => 'Sales',
            'modules' => [
                [
                    'key' => 'sales',
                    'label' => 'Data Sales',
                    'description' => 'Daftar seluruh sales.',
                    'permissions' => [
                        'sales.view' => ['label' => 'Buka halaman'],
                        'sales.update' => ['label' => 'Ubah data sales'],
                        'sales.delete' => ['label' => 'Hapus sales permanen', 'description' => 'Untuk sales yang salah input dan belum punya client, komisi, atau referral. Akun penggunanya tidak ikut terhapus. Wajib konfirmasi password. Hanya admin secara bawaan.'],
                    ],
                ],
                [
                    'key' => 'my_clients',
                    'label' => 'Client Saya',
                    'description' => 'Client milik sales yang login. Hanya berfungsi untuk user yang punya profil sales.',
                    'permissions' => [
                        'my_clients.view' => ['label' => 'Buka halaman'],
                        'my_clients.create' => ['label' => 'Daftarkan client baru'],
                        'my_clients.update' => ['label' => 'Ubah client & hapus foto'],
                    ],
                ],
                [
                    'key' => 'my_team',
                    'label' => 'Tim Saya',
                    'description' => 'Anggota tim di bawah sales yang login. Hanya untuk user yang punya profil sales.',
                    'permissions' => [
                        'my_team.view' => ['label' => 'Buka halaman'],
                        'my_team.create' => ['label' => 'Tambah anggota tim'],
                    ],
                ],
                [
                    'key' => 'packages',
                    'label' => 'Pricelist',
                    'description' => 'Paket internet.',
                    'permissions' => [
                        'packages.view' => ['label' => 'Buka halaman'],
                        'packages.create' => ['label' => 'Tambah paket'],
                        'packages.update' => ['label' => 'Ubah paket'],
                        'packages.delete' => ['label' => 'Hapus paket'],
                        'packages.manage_all' => ['label' => 'Kelola pricelist semua sales', 'description' => 'Tanpa ini, user hanya melihat & mengelola pricelist miliknya sendiri.'],
                    ],
                ],
                [
                    'key' => 'commission_rules',
                    'label' => 'Aturan Komisi',
                    'description' => 'Aturan komisi per sales.',
                    'permissions' => [
                        'commission_rules.view' => ['label' => 'Buka halaman'],
                        'commission_rules.update' => ['label' => 'Ubah aturan komisi', 'description' => 'Wajib konfirmasi password.'],
                        'commission_rules.manage_all' => ['label' => 'Kelola aturan komisi semua sales', 'description' => 'Tanpa ini, user hanya melihat aturan miliknya sendiri.'],
                    ],
                ],
                [
                    'key' => 'commissions',
                    'label' => 'Riwayat Komisi',
                    'description' => 'Komisi yang sudah dan akan dibayarkan.',
                    'permissions' => [
                        'commissions.view' => ['label' => 'Buka halaman'],
                        'commissions.view_all' => ['label' => 'Lihat komisi semua sales', 'description' => 'Tanpa ini, user hanya melihat komisi miliknya & timnya.'],
                        'commissions.mark_paid' => ['label' => 'Tandai komisi sudah dibayar'],
                    ],
                ],
                [
                    'key' => 'commission_payroll',
                    'label' => 'Payroll Komisi',
                    'description' => 'Status pembayaran komisi per sales tiap bulan dan file transfer untuk bank.',
                    'permissions' => [
                        'commission_payroll.view' => ['label' => 'Buka halaman'],
                        'commission_payroll.export' => ['label' => 'Unduh file payroll untuk bank', 'description' => 'Berisi nomor rekening sales.'],
                        'commission_payroll.pay' => ['label' => 'Tandai payroll sudah ditransfer', 'description' => 'Wajib konfirmasi password.'],
                    ],
                ],
            ],
        ],
        [
            'key' => 'teknisi',
            'label' => 'Teknisi & Jaringan',
            'modules' => [
                [
                    'key' => 'work_orders',
                    'label' => 'Work Order',
                    'description' => 'Tugas pemasangan & perbaikan.',
                    'permissions' => [
                        'work_orders.view' => ['label' => 'Buka halaman', 'description' => 'Hanya tugas yang ditugaskan ke user sendiri.'],
                        'work_orders.update' => ['label' => 'Kerjakan / update tugas'],
                        'work_orders.view_all' => ['label' => 'Lihat & kerjakan semua work order'],
                        'work_orders.create' => ['label' => 'Buat work order'],
                        'work_orders.assign' => ['label' => 'Atur client, teknisi, jenis & rute', 'description' => 'Tanpa ini, isian yang ditentukan admin terkunci saat update.'],
                        'work_orders.delete' => ['label' => 'Hapus work order'],
                        'work_orders.approve' => ['label' => 'ACC clear / kembalikan work order', 'description' => 'Pekerjaan yang ditandai selesai teknisi menunggu ACC ini dulu sebelum ditutup.'],
                    ],
                ],
                [
                    'key' => 'teknisi',
                    'label' => 'Daftar Teknisi',
                    'description' => 'Daftar teknisi dan jenisnya.',
                    'permissions' => [
                        'teknisi.view' => ['label' => 'Buka halaman'],
                        'teknisi.update' => ['label' => 'Ubah data teknisi'],
                    ],
                ],
                [
                    'key' => 'network_clients',
                    'label' => 'Lengkapi Data Jaringan',
                    'description' => 'Isi ODP dan router IP client.',
                    'permissions' => [
                        'network_clients.view' => ['label' => 'Buka halaman'],
                        'network_clients.update' => ['label' => 'Ubah data jaringan client'],
                    ],
                ],
                [
                    'key' => 'network',
                    'label' => 'Jaringan (OLT, ODC, ODP, Topologi)',
                    'description' => 'Perangkat jaringan dan peta topologi.',
                    'permissions' => [
                        'network.view' => ['label' => 'Buka halaman'],
                        'network.create' => ['label' => 'Tambah OLT/PON/ODC/ODP/port'],
                        'network.update' => ['label' => 'Ubah perangkat & posisi topologi'],
                        'network.delete' => ['label' => 'Hapus perangkat'],
                    ],
                ],
                [
                    'key' => 'damage_items',
                    'label' => 'Daftar Kerusakan',
                    'description' => 'Master jenis kerusakan untuk work order.',
                    'permissions' => [
                        'damage_items.view' => ['label' => 'Buka halaman'],
                        'damage_items.create' => ['label' => 'Tambah'],
                        'damage_items.update' => ['label' => 'Ubah'],
                        'damage_items.delete' => ['label' => 'Hapus'],
                    ],
                ],
            ],
        ],
        [
            'key' => 'master',
            'label' => 'Master Data',
            'modules' => [
                [
                    'key' => 'clients',
                    'label' => 'Data Client',
                    'description' => 'Seluruh client.',
                    'permissions' => [
                        'clients.view' => ['label' => 'Buka halaman'],
                        'clients.create' => ['label' => 'Tambah client'],
                        'clients.update' => ['label' => 'Ubah client'],
                        'clients.delete' => ['label' => 'Hapus & pulihkan client', 'description' => 'Client yang dihapus masuk sampah dan bisa dipulihkan. Ditolak kalau masih ada tagihan belum lunas.'],
                        'clients.force_delete' => ['label' => 'Hapus client permanen', 'description' => 'Untuk client yang salah input: hapus dari sampah beserta invoice, work order, dan fotonya. Ditolak kalau sudah ada pembayaran atau work order selesai. Wajib konfirmasi password. Hanya admin secara bawaan.'],
                        'clients.import' => ['label' => 'Import client dari CSV'],
                    ],
                ],
                [
                    'key' => 'users',
                    'label' => 'Pengguna',
                    'description' => 'Akun staf dan role-nya.',
                    'permissions' => [
                        'users.view' => ['label' => 'Buka halaman'],
                        'users.create' => ['label' => 'Tambah pengguna'],
                        'users.update' => ['label' => 'Ubah pengguna & role-nya'],
                        'users.delete' => ['label' => 'Hapus pengguna'],
                    ],
                ],
                [
                    'key' => 'roles',
                    'label' => 'Role & Hak Akses',
                    'description' => 'Atur role dan hak aksesnya. User hanya bisa memberikan hak akses yang ia miliki sendiri.',
                    'permissions' => [
                        'roles.view' => ['label' => 'Buka halaman'],
                        'roles.create' => ['label' => 'Buat role'],
                        'roles.update' => ['label' => 'Ubah role & hak aksesnya'],
                        'roles.delete' => ['label' => 'Hapus role'],
                    ],
                ],
                [
                    'key' => 'website',
                    'label' => 'Website',
                    'description' => 'Konten halaman depan: kontak, teks, dan foto.',
                    'permissions' => [
                        'website.view' => ['label' => 'Buka halaman'],
                        'website.update' => ['label' => 'Ubah konten & foto website'],
                    ],
                ],
            ],
        ],
        [
            'key' => 'developer',
            'label' => 'Developer',
            'modules' => [
                [
                    'key' => 'developer',
                    'label' => 'Developer Mode',
                    'description' => 'Alat bantu teknis.',
                    'permissions' => [
                        'developer.error_logs' => ['label' => 'Lihat Error Log'],
                        'developer.error_logs_delete' => ['label' => 'Hapus Error Log', 'description' => 'Wajib konfirmasi password.'],
                        'developer.bug_reports' => ['label' => 'Lihat Laporan Error dari user', 'description' => 'Screenshot & catatan yang dikirim lewat tombol "Laporkan Error", plus detail teknisnya. Juga dapat notifikasi tiap ada laporan baru.'],
                        'developer.bug_reports_manage' => ['label' => 'Tandai selesai & hapus Laporan Error'],
                        'developer.changelog' => ['label' => 'Lihat Changelog'],
                        'developer.genieacs' => ['label' => 'Uji coba GenieACS (modem)', 'description' => 'Membaca dan mengubah modem lewat API GenieACS: ubah parameter, reboot, factory reset, hapus perangkat. Hanya untuk admin.'],
                        'developer.impersonate' => ['label' => 'Login sebagai user lain (impersonate)', 'description' => 'Wajib konfirmasi password. Tidak bisa meng-impersonate admin penuh.'],
                    ],
                ],
            ],
        ],
    ];

    /**
     * Every permission key.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $keys = [];

        foreach (self::GROUPS as $group) {
            foreach ($group['modules'] as $module) {
                array_push($keys, ...array_keys($module['permissions']));
            }
        }

        return $keys;
    }

    public static function exists(string $permission): bool
    {
        return in_array($permission, self::all(), true);
    }

    /**
     * Drop unknown keys, add the page's view permission for every granted
     * action, and return the result in catalog order.
     *
     * @param  iterable<mixed>  $permissions  Raw input; non-string and unknown keys are dropped.
     * @return list<string>
     */
    public static function normalize(iterable $permissions): array
    {
        $granted = array_flip(array_filter(
            is_array($permissions) ? $permissions : iterator_to_array($permissions, false),
            fn (mixed $permission): bool => is_string($permission) && self::exists($permission),
        ));

        foreach (self::GROUPS as $group) {
            foreach ($group['modules'] as $module) {
                $viewPermission = $module['key'].'.view';
                $hasViewPermission = array_key_exists($viewPermission, $module['permissions']);

                if ($hasViewPermission && array_intersect_key($module['permissions'], $granted) !== []) {
                    $granted[$viewPermission] = true;
                }
            }
        }

        return array_values(array_filter(self::all(), fn (string $permission): bool => isset($granted[$permission])));
    }
}
