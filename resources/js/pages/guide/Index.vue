<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';
import { usePermissions } from '@/composables/usePermissions';
import { dashboard } from '@/routes';
import { invoices, payments } from '@/routes/billing';
import { index as collectorListsIndex } from '@/routes/billing/collector-lists';
import { index as clientsIndex } from '@/routes/clients';
import {
    index as collectorIndex,
    recap,
    schedule as collectorSchedule,
} from '@/routes/collector';
import { index as complaintsIndex } from '@/routes/complaints';
import {
    dashboard as financeDashboard,
    operasional as financeOperasional,
} from '@/routes/finance';
import { index } from '@/routes/guide';
import { topology } from '@/routes/network';
import { index as packagesIndex } from '@/routes/packages';
import { edit as profileEdit } from '@/routes/profile';
import { index as reportsIndex } from '@/routes/reports';
import {
    commissionRules,
    commissions,
    index as salesIndex,
} from '@/routes/sales';
import { index as salesClientsIndex } from '@/routes/sales/clients';
import { index as salesTeamIndex } from '@/routes/sales/team';
import { index as teknisiIndex } from '@/routes/teknisi';
import { index as teknisiClientsIndex } from '@/routes/teknisi/clients';
import { index as workOrdersIndex } from '@/routes/teknisi/work-orders';
import { index as usersIndex } from '@/routes/users';

type SectionRole = 'umum' | 'admin' | 'sales' | 'teknisi' | 'collector';

type Guide = {
    id: string;
    title: string;
    href?: ReturnType<typeof dashboard>;
    summary: string;
    steps: string[];
    tips?: string[];
};

type Section = {
    role: SectionRole;
    title: string;
    description: string;
    guides: Guide[];
};

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Panduan', href: index() }],
    },
});

const sections: Section[] = [
    {
        role: 'umum',
        title: 'Umum',
        description: 'Berlaku untuk semua pengguna.',
        guides: [
            {
                id: 'alur-pasang-baru',
                title: 'Client mau pasang, harus apa?',
                href: workOrdersIndex(),
                summary:
                    'Alur pasang baru (PSB) dari sales sampai teknisi selesai.',
                steps: [
                    'Sales: buka Client Saya → Tambah Client, isi nama, paket, alamat, dan tempel link sharelok. Admin otomatis dapat notifikasi.',
                    'Admin: klik notifikasi "Client Baru Perlu Dipasang" (atau Data Client → detail → Buat WO PSB). Form work order PSB langsung terbuka.',
                    'Admin: kalau ODP-nya belum ada, buat dulu di menu Topologi (klik ODC → Tambah ODP di bawahnya).',
                    'Admin: di Rencana Jalur pilih ODP, port kosong, dan isi kabel yang dibawa; pilih teknisi + pendamping, lalu Simpan.',
                    'Teknisi: buka Work Order, baca kartu Data Lapangan (alamat, Maps, paket, jalur, port, kabel), berangkat ke lokasi.',
                    'Teknisi: setelah selesai, isi kabel terpakai, IP router, SN modem, redaman, foto, lalu ubah status ke Selesai.',
                ],
                tips: [
                    'PSB = Pasang Baru. Saat status Selesai, data ODP/port/IP/SN otomatis masuk ke data client dan topologi.',
                ],
            },
            {
                id: 'alur-tarik-jalur',
                title: 'Mau tarik jalur / jaringan baru?',
                href: workOrdersIndex(),
                summary: 'Membuka jaringan baru (tarik kabel) ke ODP baru.',
                steps: [
                    'Admin: buka Topologi, klik ODC asal → "Tambah ODP di bawahnya", isi kode, nama, dan splitter.',
                    'Admin: buka Work Order → Tambah, pilih Jenis "Pembukaan Jaringan", Client boleh "Tanpa client".',
                    'Admin: di Rencana Jalur pilih ODP baru tadi dan isi kabel yang dibawa (meter); biaya dihitung per km dari angka ini.',
                    'Teknisi: kerjakan di lapangan, isi kabel terpakai dan foto, lalu ubah status ke Selesai.',
                ],
            },
            {
                id: 'istilah',
                title: 'Arti istilah',
                summary: 'Istilah yang sering muncul di aplikasi.',
                steps: [
                    'PSB = Pasang Baru (pemasangan internet untuk client baru).',
                    'OLT = perangkat pusat di kantor; ODC = kotak pembagi besar; ODP = kotak pembagi dekat rumah client (tempat kabel ke rumah dicolok).',
                    'Port = lubang di ODP tempat kabel client dicolok. Splitter 1:8 berarti 8 port.',
                    'Redaman = kekuatan sinyal di rumah client (dBm); makin mendekati 0 makin bagus, biasanya -15 s/d -25.',
                    'Status work order: Menunggu → Dikerjakan → Selesai (atau Dibatalkan).',
                ],
            },
            {
                id: 'akun',
                title: 'Login & pengaturan akun',
                href: profileEdit(),
                summary:
                    'Masuk ke aplikasi, ubah profil, ganti password, dan amankan akun.',
                steps: [
                    'Login di halaman admin memakai email atau no. HP beserta password.',
                    'Buka menu akun (pojok kiri bawah) → Settings untuk mengubah nama, email, dan no. HP.',
                    'Di tab Security, ganti password dan aktifkan autentikasi dua faktor (2FA) atau passkey.',
                    'Klik ikon matahari/bulan di header untuk ganti tema terang, gelap, atau ikuti sistem (juga tersedia di tab Appearance).',
                ],
                tips: [
                    'Jika akun Anda diwajibkan memakai 2FA, aplikasi akan selalu membuka halaman Security sampai 2FA aktif.',
                ],
            },
            {
                id: 'dashboard',
                title: 'Dashboard',
                href: dashboard(),
                summary: 'Ringkasan pekerjaan Anda bulan ini, sesuai role.',
                steps: [
                    'Admin melihat ringkasan perusahaan: client aktif, pemasukan, tagihan lunas/belum, komplain, dan work order aktif.',
                    'Sales melihat jumlah client, revenue, komisi, dan setoran bulan ini.',
                    'Teknisi melihat work order pending, sedang dikerjakan, selesai, dan jadwal terdekat.',
                    'Collector melihat tagihan yang perlu ditagih dan setoran tunai bulan ini.',
                    'Angka diperbarui otomatis setiap menit; klik Perbarui untuk memuat ulang sekarang.',
                    'Arahkan kursor ke grafik untuk melihat nilai tiap bulan; kartu angka bisa diklik untuk membuka halaman terkait.',
                ],
            },
            {
                id: 'notifikasi',
                title: 'Notifikasi',
                summary:
                    'Ikon lonceng di header memberi tahu hal yang perlu Anda tindak lanjuti.',
                steps: [
                    'Angka di lonceng menunjukkan notifikasi yang belum dibaca.',
                    'Klik lonceng, lalu klik notifikasi untuk langsung membuka halaman terkait.',
                    'Gunakan "Tandai semua dibaca" untuk membersihkan daftar.',
                ],
                tips: [
                    'Notifikasi yang dikirim: work order ditugaskan (teknisi), komisi dibayar (sales), komplain baru (admin), dan ringkasan tagihan jatuh tempo setiap pukul 08:00 (collector).',
                ],
            },
            {
                id: 'konfirmasi-password',
                title: 'Konfirmasi password',
                summary: 'Aksi sensitif meminta Anda mengetik ulang password.',
                steps: [
                    'Saat mengubah aturan komisi atau mengganti paket pelanggan, muncul dialog "Konfirmasi Password".',
                    'Masukkan password akun Anda lalu klik Konfirmasi; aksi otomatis dilanjutkan.',
                    'Setelah dikonfirmasi, Anda tidak akan ditanya lagi selama 3 jam.',
                ],
            },
        ],
    },
    {
        role: 'admin',
        title: 'Admin',
        description: 'Mengelola seluruh data, penagihan, dan keuangan.',
        guides: [
            {
                id: 'pengguna',
                title: 'Manajemen pengguna',
                href: usersIndex(),
                summary: 'Membuat akun staf dan menentukan role-nya.',
                steps: [
                    'Buka Pengguna → Tambah User, isi nama, email, no. HP, dan password.',
                    'Pilih satu atau beberapa role: admin, sales, teknisi, collector.',
                    'Untuk role teknisi, pilih jenisnya (maintenance atau PSB).',
                    'Akun dengan role sales atau teknisi otomatis mendapat profil Sales/Teknisi.',
                ],
                tips: [
                    'User yang masih memegang client sebagai sales tidak bisa dihapus.',
                ],
            },
            {
                id: 'paket',
                title: 'Pricelist (paket internet)',
                href: packagesIndex(),
                summary:
                    'Daftar paket beserta kecepatan, harga bulanan, dan pemiliknya.',
                steps: [
                    'Buka Client → Pricelist → Tambah Paket, isi nama, kecepatan (Mbps), harga per bulan, dan deskripsi.',
                    'Pilih Milik: "Umum" agar bisa dijual semua sales, atau pilih sales tertentu agar paket hanya muncul untuk sales itu.',
                    'Ubah status ke Nonaktif agar paket tidak bisa dipilih untuk client baru dan tidak tampil di landing page.',
                ],
                tips: ['Paket yang masih dipakai client tidak bisa dihapus.'],
            },
            {
                id: 'data-client',
                title: 'Data client',
                href: clientsIndex(),
                summary:
                    'Data lengkap pelanggan, termasuk jaringan dan tagihan.',
                steps: [
                    'Klik Tambah Client, isi informasi pelanggan, sales, paket, dan tanggal pasang. Tagihan jatuh tempo tiap bulan di tanggal pasang, mulai bulan berikutnya (bayar di akhir).',
                    'Di bagian Jaringan, pilih ODP, port yang kosong, dan panjang kabel; isi IP router dan SN modem bila sudah ada.',
                    'Di bagian Alamat, pilih wilayah lalu tandai lokasi di peta.',
                    'Klik ikon mata untuk melihat detail: info pembayaran per bulan dan "Riwayat Aktivitas" (tagihan, pembayaran, dan work order dalam satu timeline).',
                ],
                tips: [
                    'Client tidak bisa dihapus agar riwayat tagihan aman; ubah statusnya menjadi nonaktif.',
                ],
            },
            {
                id: 'data-sales',
                title: 'Data sales',
                href: salesIndex(),
                summary: 'Mengatur struktur kepala sales dan referral.',
                steps: [
                    'Klik edit pada sales, pilih kepala (atasan) bila sales tersebut adalah referral.',
                    'Ubah status ke nonaktif untuk sales yang sudah berhenti.',
                ],
                tips: [
                    'Struktur hanya 1 tingkat: referral tidak bisa jadi atasan, dan sales yang sudah punya referral tidak bisa dijadikan referral.',
                ],
            },
            {
                id: 'aturan-komisi-admin',
                title: 'Aturan komisi (admin)',
                href: commissionRules(),
                summary: 'Menentukan besaran komisi tiap sales.',
                steps: [
                    'Klik edit pada sales, lalu konfirmasi password bila diminta.',
                    'Isi komisi Self (client yang dia closing sendiri) dan Referral (client yang di-closing anak buahnya), masing-masing first join dan bulanan.',
                    'Gunakan mode Persen bila ingin menghitung dari harga paket; yang tersimpan tetap nominal Rupiah.',
                ],
            },
            {
                id: 'riwayat-komisi-admin',
                title: 'Riwayat komisi & pembayaran komisi',
                href: commissions(),
                summary: 'Memantau dan membayarkan komisi sales.',
                steps: [
                    'Lihat total komisi bulan ini, rata-rata 6 bulan, potensi, dan papan peringkat sales.',
                    'Setelah komisi dibayarkan, klik "Tandai Dibayar"; sales yang bersangkutan mendapat notifikasi.',
                ],
                tips: [
                    'Komisi first join baru tercatat setelah tagihan pertama client lunas; komisi bulanan tercatat setiap tagihan lunas.',
                ],
            },
            {
                id: 'invoice',
                title: 'Invoice',
                href: invoices(),
                summary: 'Tagihan bulanan seluruh pelanggan.',
                steps: [
                    'Tagihan terbit otomatis setiap tanggal 1 pukul 01:00 sesuai harga paket client.',
                    'Gunakan filter status, periode, sales, dan kolektor untuk mempersempit daftar.',
                    'Klik Detail pada invoice untuk melihat data pelanggan dan riwayat pembayarannya.',
                    'Di dialog Detail, klik Terima Bayaran untuk mencatat pembayaran tunai: bisa melunasi tunggakan sekaligus membayar beberapa bulan ke depan.',
                    'Klik Ubah Paket untuk upgrade/downgrade (perlu konfirmasi password); harga baru berlaku mulai periode yang belum ditagih.',
                    'Klik Bayar Midtrans untuk membuat link pembayaran online.',
                ],
                tips: [
                    'Pembayaran kurang dari nominal tagihan tidak membuat tagihan lunas; sisanya tercatat sebagai tunggakan.',
                    'Tahan Shift/Ctrl sambil klik untuk memilih beberapa baris sekaligus.',
                ],
            },
            {
                id: 'pembayaran',
                title: 'Pembayaran',
                href: payments(),
                summary:
                    'Semua pembayaran yang masuk (tunai, transfer, online).',
                steps: [
                    'Lihat siapa yang membayar, metodenya, kolektor penerima, dan tanggalnya.',
                ],
            },
            {
                id: 'list-penagihan',
                title: 'Pembagian rute',
                href: collectorListsIndex(),
                summary: 'Membagi pelanggan ke kolektor.',
                steps: [
                    'Klik Buat Rute, beri nama, lalu pilih kolektornya.',
                    'Isi rute dengan semua client dari satu sales sekaligus, atau pilih client satu per satu.',
                    'Kolektor otomatis hanya melihat tagihan client yang ada di rute miliknya, lewat Tagih Pelanggan dan Jadwal Penagihan.',
                ],
                tips: ['Satu client hanya bisa berada di satu rute.'],
            },
            {
                id: 'laporan',
                title: 'Laporan performa sales',
                href: reportsIndex(),
                summary: 'Kinerja dan komisi seluruh sales.',
                steps: [
                    'Pilih tahun, lalu (opsional) bulan; grafik otomatis berubah ke tren harian.',
                    'Bandingkan jumlah client, komisi, revenue, dan setoran tiap sales di tabel.',
                ],
            },
            {
                id: 'komplain',
                title: 'Komplain',
                href: complaintsIndex(),
                summary: 'Keluhan pelanggan dan status penanganannya.',
                steps: [
                    'Keluhan dari portal pelanggan otomatis masuk ke sini dan memicu notifikasi.',
                    'Klik Catat Komplain untuk mencatat keluhan yang dilaporkan lewat telepon/WA.',
                    'Ubah status langsung dari tabel: Baru → Diproses → Selesai.',
                ],
            },
            {
                id: 'finance-operasional',
                title: 'Finance: operasional',
                href: financeOperasional(),
                summary: 'Mencatat pengeluaran perusahaan.',
                steps: [
                    'Pilih bulan, lalu klik Tambah Pengeluaran.',
                    'Isi tanggal, kategori, nominal, keterangan, dan (opsional) foto bukti/nota.',
                    'Ringkasan per kategori tampil di atas tabel.',
                ],
            },
            {
                id: 'finance-dashboard',
                title: 'Finance: dashboard',
                href: financeDashboard(),
                summary: 'Arus kas perusahaan per tahun.',
                steps: [
                    'Pilih tahun untuk melihat pemasukan vs pengeluaran per bulan dan laba bersih.',
                    'Klik nama bulan di tabel untuk membuka pengeluaran bulan tersebut.',
                ],
                tips: [
                    'Piutang adalah total tagihan yang belum lunas saat ini, dari semua periode.',
                ],
            },
            {
                id: 'work-order-admin',
                title: 'Membuat work order',
                href: workOrdersIndex(),
                summary: 'Menugaskan pekerjaan ke teknisi.',
                steps: [
                    'Saat sales mendaftarkan client baru, admin mendapat notifikasi "Client Baru Perlu Dipasang" — klik untuk langsung membuka form WO PSB client tersebut.',
                    'Bisa juga dari Data Client → detail client → tombol "Buat WO PSB" / "Buat WO Maintenance".',
                    'Pilih teknisi utama dan teknisi pendamping (pasangan), jenis, dan jadwal. Untuk tarik kabel / jaringan baru pilih jenis "Pembukaan Jaringan".',
                    'Kedua teknisi langsung mendapat notifikasi.',
                ],
            },
            {
                id: 'data-teknisi-admin',
                title: 'Data teknisi',
                href: teknisiIndex(),
                summary: 'Daftar teknisi dan beban kerjanya.',
                steps: [
                    'Lihat jumlah work order pending, sedang dikerjakan, dan selesai per teknisi.',
                    'Klik edit untuk mengubah jenis teknisi (maintenance/PSB).',
                    'Untuk menambah teknisi, buat user baru dengan role teknisi di menu Pengguna.',
                ],
            },
        ],
    },
    {
        role: 'sales',
        title: 'Sales',
        description: 'Mendaftarkan pelanggan dan memantau komisi.',
        guides: [
            {
                id: 'client-saya',
                title: 'Client saya',
                href: salesClientsIndex(),
                summary: 'Mendaftarkan dan mengelola pelanggan milik Anda.',
                steps: [
                    'Klik Tambah Client, isi nama, no. HP, paket, dan tanggal pasang.',
                    'Tempel link share-location dari WhatsApp lalu klik Terapkan, atau geser pin di peta.',
                    'Ambil foto rumah/lokasi langsung dari kamera HP atau pilih beberapa foto dari galeri.',
                    'Buka detail client untuk melihat jalur jaringan dan status tagihan terakhir.',
                ],
                tips: [
                    'Anda hanya melihat client milik Anda sendiri.',
                    'Komisi first join cair setelah tagihan pertama client lunas.',
                ],
            },
            {
                id: 'tim-saya',
                title: 'Tim saya (kepala sales)',
                href: salesTeamIndex(),
                summary: 'Merekrut dan memantau anak buah.',
                steps: [
                    'Klik Tambah Anak Buah, isi nama, email, no. HP, dan password; akun login langsung dibuat.',
                    'Lihat jumlah client dan komisi bulan ini tiap anak buah.',
                ],
                tips: [
                    'Hanya kepala sales (yang tidak punya atasan) yang bisa merekrut.',
                ],
            },
            {
                id: 'aturan-komisi-sales',
                title: 'Aturan komisi',
                href: commissionRules(),
                summary: 'Mengatur komisi referral Anda.',
                steps: [
                    'Klik edit pada baris Anda, lalu konfirmasi password bila diminta.',
                    'Atur komisi Referral, yaitu bagian Anda dari client yang di-closing anak buah.',
                ],
                tips: [
                    'Komisi Self (dari client Anda sendiri) hanya bisa diatur admin.',
                ],
            },
            {
                id: 'riwayat-komisi-sales',
                title: 'Riwayat komisi',
                href: commissions(),
                summary: 'Komisi yang sudah tercatat dan statusnya.',
                steps: [
                    'Lihat total komisi bulan ini, potensi komisi, dan grafik tren.',
                    'Kartu "Setoran" menunjukkan revenue client Anda dikurangi komisi.',
                    'Kepala sales juga melihat komisi tiap anak buah.',
                ],
            },
            {
                id: 'paket-sales',
                title: 'Pricelist saya',
                href: packagesIndex(),
                summary: 'Paket yang bisa Anda tawarkan ke calon pelanggan.',
                steps: [
                    'Buka Client → Pricelist untuk melihat paket umum dan paket milik Anda.',
                    'Klik Tambah Paket untuk membuat paket Anda sendiri (nama, kecepatan, harga); paket umum dan paket sales lain tidak bisa Anda ubah.',
                    'Saat mendaftarkan client, hanya paket dari pricelist Anda yang bisa dipilih.',
                ],
            },
        ],
    },
    {
        role: 'teknisi',
        title: 'Teknisi',
        description: 'Mengerjakan pemasangan, perbaikan, dan data jaringan.',
        guides: [
            {
                id: 'work-order-teknisi',
                title: 'Mengerjakan work order',
                href: workOrdersIndex(),
                summary: 'Melaporkan hasil pekerjaan di lapangan.',
                steps: [
                    'Ada client baru mau pasang? Admin membuat WO PSB untuk Anda (dan pasangan Anda); notifikasi tugas baru akan muncul di lonceng.',
                    'Buka Work Order; Anda melihat tugas yang ditugaskan ke Anda, baik sebagai teknisi utama maupun pendamping.',
                    'Klik edit, ubah status menjadi Dikerjakan saat mulai bekerja.',
                    'Di bagian Detail PON, isi ODP, port yang dicolok, kabel dipakai (meter), IP router, SN modem, redaman, dan foto instalasi.',
                    'Untuk maintenance, pilih kerusakan yang diperbaiki dari daftar (diisi admin di menu Daftar Kerusakan).',
                    'Ubah status menjadi Selesai; ODP, IP router, SN modem, dan port otomatis tersalin ke data client dan topologi.',
                ],
                tips: [
                    'Biaya PSB tetap Rp100.000. Tarik kabel / jaringan baru dibuat sebagai WO "Pembukaan Jaringan" dengan biaya Rp400.000 per km kabel. Biaya maintenance adalah jumlah item kerusakan.',
                    'Port hanya bisa dipilih dari port ODP yang masih kosong.',
                ],
            },
            {
                id: 'client-teknis',
                title: 'Data client (teknis)',
                href: teknisiClientsIndex(),
                summary: 'Melengkapi jalur ODP dan IP router tanpa work order.',
                steps: ['Cari client, klik edit, lalu isi ODP dan IP router.'],
            },
            {
                id: 'topologi',
                title: 'Topologi jaringan',
                href: topology(),
                summary: 'Diagram OLT → ODC → ODP → client beserta daya optik.',
                steps: [
                    'Klik tombol Tambah OLT di atas diagram untuk membuat OLT baru.',
                    'Klik sebuah node (OLT/ODC/ODP), lalu di panel detail pilih "Tambah ODC di bawahnya" / "Tambah ODP di bawahnya" untuk menambah jalur, atau "Edit". Di komputer bisa juga lewat klik kanan.',
                    'Geser node untuk merapikan; posisi tersimpan otomatis dan menempel ke grid.',
                    'Ctrl/Cmd + scroll untuk zoom, klik-tahan di area kosong untuk menggeser tampilan.',
                    'Tahan Shift/Ctrl sambil klik atau tarik kotak untuk memilih banyak node lalu geser bersamaan.',
                    'Klik node untuk membuka panel detail: daya input/output, port, dan catatan.',
                ],
                tips: [
                    'Daya optik dihitung berantai otomatis setiap ada perubahan splitter atau kabel.',
                ],
            },
            {
                id: 'data-teknisi',
                title: 'Data teknisi',
                href: teknisiIndex(),
                summary: 'Melihat beban kerja seluruh teknisi.',
                steps: [
                    'Lihat jumlah work order pending, dikerjakan, dan selesai per teknisi.',
                ],
            },
        ],
    },
    {
        role: 'collector',
        title: 'Collector',
        description: 'Menagih pelanggan di lapangan.',
        guides: [
            {
                id: 'tagihan-berjalan',
                title: 'Tagihan berjalan',
                href: collectorIndex(),
                summary: 'Daftar tagihan yang harus Anda tagih.',
                steps: [
                    'Tab "Perlu Ditagih" berisi tagihan yang jatuh tempo ≤ 3 hari atau sudah terlambat.',
                    'Klik Detail untuk melihat alamat, no. HP, peta, dan riwayat pembayaran pelanggan.',
                    'Klik Terima Bayaran setelah menerima uang; centang tunggakan yang dibayar, atau tambah bulan berikutnya untuk bayar di muka.',
                    'Tab "Lunas Bulan Ini" berisi tagihan yang sudah dibayar sebagai checklist.',
                ],
                tips: [
                    'Setiap pukul 08:00 Anda mendapat notifikasi ringkasan tagihan yang perlu ditagih.',
                    'Bila pelanggan membayar kurang dari tagihan, sisanya tetap tercatat sebagai tunggakan.',
                ],
            },
            {
                id: 'jadwal-penagihan',
                title: 'Jadwal penagihan',
                href: collectorSchedule(),
                summary:
                    'Kalender siapa ditagih kapan, plus peringatan tagihan 3 hari ke depan.',
                steps: [
                    'Kartu di atas menunjukkan pelanggan yang terlambat, dijadwalkan hari ini, dan 3 hari ke depan.',
                    'Kalender menampilkan jumlah tagihan per tanggal; klik tanggal untuk melihat daftar pelanggannya.',
                    'Tagihan jatuh tempo di tanggal pasang pelanggan, mulai sebulan setelah pasang (bayar di akhir).',
                    'Bila penagihan gagal, klik Gagal Tagih, tulis keterangannya, lalu pilih kapan ditagih lagi (besok, 3 hari, seminggu, bulan depan, atau tanggal lain).',
                ],
                tips: [
                    'Tagihan yang dijadwalkan ulang pindah ke tanggal yang disepakati, tetapi tetap dihitung terlambat dari jatuh temponya.',
                ],
            },
            {
                id: 'rekap-tagihan',
                title: 'Rekap tagihan',
                href: recap(),
                summary: 'Hasil penagihan per bulan.',
                steps: [
                    'Pilih tahun dan bulan.',
                    'Lihat jumlah tagihan, yang lunas, yang belum, persentase tertagih, dan setoran tunai Anda.',
                ],
            },
        ],
    },
];

const page = usePage();
const userRoles = computed(() => page.props.auth.user.roles ?? []);
const { isSuperAdmin: isAdmin } = usePermissions();

const visibleSections = computed(() =>
    sections.filter(
        (section) =>
            section.role === 'umum' ||
            isAdmin.value ||
            userRoles.value.includes(section.role),
    ),
);

const search = ref('');

function matchesSearch(guide: Guide): boolean {
    const term = search.value.trim().toLowerCase();

    if (!term) {
        return true;
    }

    return [guide.title, guide.summary, ...guide.steps, ...(guide.tips ?? [])]
        .join(' ')
        .toLowerCase()
        .includes(term);
}

const filteredSections = computed(() =>
    visibleSections.value
        .map((section) => ({
            ...section,
            guides: section.guides.filter(matchesSearch),
        }))
        .filter((section) => section.guides.length > 0),
);
</script>

<template>
    <Head title="Panduan" />

    <div class="flex flex-col gap-6 p-4">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-lg font-semibold">Panduan Penggunaan</h1>
                <p class="text-sm text-muted-foreground">
                    Cara memakai setiap halaman yang bisa Anda akses.
                    <template v-if="!isAdmin">
                        Panduan ditampilkan sesuai role Anda.
                    </template>
                </p>
            </div>

            <div class="relative w-full sm:w-72">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                    v-model="search"
                    placeholder="Cari panduan..."
                    class="pl-9"
                />
            </div>
        </div>

        <nav class="flex flex-wrap gap-2">
            <a
                v-for="section in filteredSections"
                :key="section.role"
                :href="`#${section.role}`"
            >
                <Badge variant="outline">
                    {{ section.title }} ({{ section.guides.length }})
                </Badge>
            </a>
        </nav>

        <p
            v-if="filteredSections.length === 0"
            class="text-sm text-muted-foreground"
        >
            Tidak ada panduan yang cocok dengan "{{ search }}".
        </p>

        <section
            v-for="section in filteredSections"
            :id="section.role"
            :key="section.role"
            class="flex scroll-mt-4 flex-col gap-3"
        >
            <div>
                <h2 class="font-semibold">{{ section.title }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{ section.description }}
                </p>
            </div>

            <details
                v-for="guide in section.guides"
                :key="guide.id"
                class="group rounded-lg border border-sidebar-border/70 dark:border-sidebar-border"
            >
                <summary
                    class="flex cursor-pointer list-none items-center justify-between gap-4 p-4"
                >
                    <div>
                        <p class="font-medium">{{ guide.title }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ guide.summary }}
                        </p>
                    </div>
                    <ArrowRight
                        class="size-4 shrink-0 text-muted-foreground transition-transform group-open:rotate-90"
                    />
                </summary>

                <div
                    class="flex flex-col gap-3 border-t border-sidebar-border/70 p-4 text-sm dark:border-sidebar-border"
                >
                    <ol class="list-decimal space-y-1 pl-5">
                        <li
                            v-for="(step, stepIndex) in guide.steps"
                            :key="stepIndex"
                        >
                            {{ step }}
                        </li>
                    </ol>

                    <ul
                        v-if="guide.tips?.length"
                        class="space-y-1 rounded-md bg-muted/50 p-3 text-muted-foreground"
                    >
                        <li
                            v-for="(tip, tipIndex) in guide.tips"
                            :key="tipIndex"
                        >
                            💡 {{ tip }}
                        </li>
                    </ul>

                    <Link
                        v-if="guide.href"
                        :href="guide.href"
                        class="inline-flex items-center gap-1 self-start font-medium underline underline-offset-4"
                    >
                        Buka halaman
                        <ArrowRight class="size-3" />
                    </Link>
                </div>
            </details>
        </section>
    </div>
</template>
