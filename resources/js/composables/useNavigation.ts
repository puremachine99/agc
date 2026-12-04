import type { InertiaLinkProps } from '@inertiajs/vue3';
import type { LucideIcon } from '@lucide/vue';
import {
    BarChart3,
    BookOpen,
    Briefcase,
    Code2,
    CreditCard,
    Globe,
    LayoutGrid,
    MessageCircleWarning,
    Package,
    PiggyBank,
    Settings,
    ShieldCheck,
    UserCog,
    Users,
    Wallet,
    Wrench,
} from '@lucide/vue';
import { computed } from 'vue';
import { usePermissions } from '@/composables/usePermissions';
import { dashboard } from '@/routes';
import { edit as appearanceEdit } from '@/routes/appearance';
import { invoices, payments } from '@/routes/billing';
import { index as collectorListsIndex } from '@/routes/billing/collector-lists';
import { index as clientsIndex } from '@/routes/clients';
import {
    index as collectorIndex,
    recap,
    schedule as collectorSchedule,
} from '@/routes/collector';
import { index as collectorDepositsIndex } from '@/routes/collector/deposits';
import { index as complaintsIndex } from '@/routes/complaints';
import { index as damageItemsIndex } from '@/routes/damage-items';
import { index as bugReportsIndex } from '@/routes/developer/bug-reports';
import { index as changelogIndex } from '@/routes/developer/changelog';
import { index as errorLogsIndex } from '@/routes/developer/error-logs';
import { index as genieAcsIndex } from '@/routes/developer/genieacs';
import { index as impersonateIndex } from '@/routes/developer/impersonate';
import {
    dashboard as financeDashboard,
    investasi as financeInvestasi,
    operasional as financeOperasional,
} from '@/routes/finance';
import { index as guideIndex } from '@/routes/guide';
import { topology } from '@/routes/network';
import { index as packagesIndex } from '@/routes/packages';
import { edit as profileEdit } from '@/routes/profile';
import { index as reportsIndex } from '@/routes/reports';
import { index as rolesIndex } from '@/routes/roles';
import {
    commissionRules,
    commissions,
    index as salesIndex,
    payroll,
} from '@/routes/sales';
import { index as salesClientsIndex } from '@/routes/sales/clients';
import { index as salesTeamIndex } from '@/routes/sales/team';
import { edit as securityEdit } from '@/routes/security';
import { index as teknisiIndex } from '@/routes/teknisi';
import { index as teknisiClientsIndex } from '@/routes/teknisi/clients';
import { index as workOrdersIndex } from '@/routes/teknisi/work-orders';
import { index as usersIndex } from '@/routes/users';
import { edit as websiteEdit } from '@/routes/website';
import type { NavItem } from '@/types';

type Href = NonNullable<InertiaLinkProps['href']>;

/** Menu Developer > GenieACS is hidden for now; the page itself still works by URL. */
const SHOW_GENIEACS_MENU = false;

/**
 * Who may see an entry (Pengguna → Role & Hak Akses):
 * - `permission`: shown when the user has any of these permissions; entries
 *   without one are visible to every staff user.
 * - `profile`: also requires a linked sales/teknisi profile — these pages
 *   show "my own" data and are empty without one.
 * - `hideIf`: hidden when the user has this permission, for slim pages that
 *   duplicate a fuller page the user already sees elsewhere.
 */
type Visibility = {
    permission?: string | string[];
    profile?: 'sales' | 'teknisi';
    hideIf?: string;
};

/**
 * Words people type to find a page besides its title — synonyms, field
 * jargon and the features inside it — so "untung" finds the finance
 * dashboard and "nunggak" finds overdue invoices.
 */
type Searchable = {
    keywords?: string[];
    description?: string;
};

type PermissionNavItem = NavItem &
    Visibility &
    Searchable & {
        items?: PermissionNavItem[];
    };

type NavSection = {
    label: string;
    items: PermissionNavItem[];
};

/** A spot inside a page, or a pre-filtered view, that search can jump to. */
type Shortcut = Visibility &
    Searchable & {
        title: string;
        href: Href;
        group: 'Fitur' | 'Pengaturan';
        /** The page it lives on, shown next to the title. */
        parent: string;
        icon: LucideIcon;
    };

export type SearchEntry = {
    id: string;
    title: string;
    href: Href;
    group: string;
    /** Where it sits in the menu, e.g. "Keuangan › Finance". */
    trail: string;
    description?: string;
    keywords: string[];
    icon?: LucideIcon;
};

const sectionsDefinition: NavSection[] = [
    {
        label: 'Menu',
        items: [
            {
                title: 'Dashboard',
                href: dashboard(),
                icon: LayoutGrid,
                keywords: ['beranda', 'home', 'ringkasan', 'utama'],
                description: 'Ringkasan harian',
            },
            {
                title: 'Komplain',
                href: complaintsIndex(),
                icon: MessageCircleWarning,
                permission: 'complaints.view',
                keywords: [
                    'keluhan',
                    'gangguan',
                    'aduan',
                    'tiket',
                    'internet mati',
                    'lemot',
                    'los',
                ],
                description: 'Keluhan & gangguan pelanggan',
            },
            {
                // Filters itself down to the guides for the user's roles.
                title: 'Panduan',
                href: guideIndex(),
                icon: BookOpen,
                keywords: ['bantuan', 'help', 'tutorial', 'cara', 'manual'],
                description: 'Cara pakai aplikasi',
            },
        ],
    },
    {
        label: 'Keuangan',
        items: [
            {
                title: 'Billing',
                href: invoices(),
                icon: CreditCard,
                items: [
                    {
                        title: 'Invoice',
                        href: invoices(),
                        permission: 'invoices.view',
                        keywords: [
                            'tagihan',
                            'faktur',
                            'tunggakan',
                            'nunggak',
                            'belum bayar',
                            'generate tagihan',
                            'jatuh tempo',
                            'midtrans',
                        ],
                        description: 'Tagihan bulanan pelanggan',
                    },
                    {
                        title: 'Pembayaran',
                        href: payments(),
                        permission: 'payments.view',
                        keywords: [
                            'bayar',
                            'uang masuk',
                            'transaksi',
                            'tunai',
                            'cash',
                            'transfer',
                            'kwitansi',
                            'riwayat bayar',
                            'input riwayat',
                        ],
                        description: 'Semua pembayaran yang masuk',
                    },
                ],
            },
            {
                title: 'Finance',
                href: financeDashboard(),
                icon: PiggyBank,
                items: [
                    {
                        title: 'Dashboard',
                        href: financeDashboard(),
                        permission: 'finance.view',
                        keywords: [
                            'keuangan',
                            'keuntungan',
                            'untung',
                            'profit',
                            'laba',
                            'rugi',
                            'omset',
                            'omzet',
                            'pendapatan',
                            'penghasilan',
                            'arus kas',
                            'cashflow',
                            'margin',
                            'mrr',
                            'arpu',
                        ],
                        description: 'Omset, penerimaan, biaya & laba',
                    },
                    {
                        title: 'Operasional',
                        href: financeOperasional(),
                        permission: 'expenses.view',
                        keywords: [
                            'pengeluaran',
                            'biaya',
                            'belanja',
                            'beban',
                            'expense',
                            'bandwidth',
                            'listrik',
                            'sewa',
                            'gaji',
                            'bensin',
                            'transportasi',
                            'nota',
                        ],
                        description: 'Catat pengeluaran operasional',
                    },
                    {
                        title: 'Modal Client',
                        href: financeInvestasi(),
                        permission: 'finance.view',
                        keywords: [
                            'investasi',
                            'balik modal',
                            'rab',
                            'modem',
                            'material',
                            'untung per client',
                        ],
                        description: 'Modal pasang & lama balik modal',
                    },
                ],
            },
            {
                title: 'Laporan',
                href: reportsIndex(),
                icon: BarChart3,
                permission: 'reports.view',
                keywords: ['report', 'rekap', 'statistik', 'grafik', 'analisa'],
                description: 'Laporan & statistik',
            },
        ],
    },
    {
        label: 'Tim',
        items: [
            {
                title: 'Sales',
                href: commissionRules(),
                icon: Briefcase,
                items: [
                    {
                        title: 'Data Sales',
                        href: salesIndex(),
                        permission: 'sales.view',
                        keywords: ['marketing', 'agen', 'reseller', 'rekening'],
                        description: 'Daftar sales & kepala tim',
                    },
                    {
                        title: 'Client Saya',
                        href: salesClientsIndex(),
                        permission: 'my_clients.view',
                        profile: 'sales',
                        keywords: ['pelanggan saya', 'closing', 'daftar baru'],
                    },
                    {
                        title: 'Tim Saya',
                        href: salesTeamIndex(),
                        permission: 'my_team.view',
                        profile: 'sales',
                        keywords: ['anak buah', 'downline', 'referral'],
                    },
                    {
                        // Users managing every pricelist find it under
                        // Master Data instead.
                        title: 'Pricelist',
                        href: packagesIndex(),
                        permission: 'packages.view',
                        hideIf: 'packages.manage_all',
                        keywords: ['paket', 'harga', 'tarif', 'mbps'],
                    },
                    {
                        title: 'Aturan Komisi',
                        href: commissionRules(),
                        permission: 'commission_rules.view',
                        keywords: [
                            'setting komisi',
                            'tarif komisi',
                            'first join',
                            'bonus',
                            'fee sales',
                        ],
                        description: 'Besaran komisi tiap sales',
                    },
                    {
                        title: 'Riwayat Komisi',
                        href: commissions(),
                        permission: 'commissions.view',
                        keywords: [
                            'komisi',
                            'bonus sales',
                            'fee',
                            'first join',
                            'bulanan',
                            'penghasilan sales',
                        ],
                        description: 'Komisi yang sudah & belum dibayar',
                    },
                    {
                        title: 'Payroll Komisi',
                        href: payroll(),
                        permission: 'commission_payroll.view',
                        keywords: [
                            'gajian',
                            'pencairan',
                            'bayar komisi',
                            'slip',
                            'transfer komisi',
                        ],
                        description: 'Cairkan komisi sales per periode',
                    },
                ],
            },
            {
                title: 'Teknisi',
                href: workOrdersIndex(),
                icon: Wrench,
                items: [
                    {
                        title: 'Work Order (Tugas)',
                        href: workOrdersIndex(),
                        permission: 'work_orders.view',
                        keywords: [
                            'wo',
                            'tugas',
                            'psb',
                            'pasang baru',
                            'instalasi',
                            'maintenance',
                            'perbaikan',
                            'tarik kabel',
                            'jadwal',
                        ],
                        description: 'Tugas pemasangan & perbaikan',
                    },
                    {
                        title: 'Daftar Teknisi',
                        href: teknisiIndex(),
                        permission: 'teknisi.view',
                        keywords: ['tukang', 'mitra teknisi', 'upah teknisi'],
                    },
                    {
                        // A slim duplicate (ODP + router IP) of the full
                        // Data Client page under Master Data.
                        title: 'Lengkapi Data Jaringan',
                        href: teknisiClientsIndex(),
                        permission: 'network_clients.view',
                        hideIf: 'clients.update',
                        keywords: ['odp', 'ip router', 'sn modem', 'port'],
                    },
                    {
                        title: 'Topologi',
                        href: topology(),
                        permission: 'network.view',
                        keywords: [
                            'jaringan',
                            'peta',
                            'map',
                            'odp',
                            'odc',
                            'olt',
                            'splitter',
                            'redaman',
                            'kabel',
                            'fiber',
                            'diagram',
                        ],
                        description: 'Peta & diagram jaringan fiber',
                    },
                    {
                        title: 'Daftar Kerusakan',
                        href: damageItemsIndex(),
                        permission: 'damage_items.view',
                        keywords: ['rusak', 'biaya perbaikan', 'sparepart'],
                    },
                ],
            },
            {
                // Any user can be assigned a collection list (Pembagian Rute);
                // the page only shows tasks assigned to whoever is logged in
                // unless they may see every list.
                title: 'Collector',
                href: collectorIndex(),
                icon: Wallet,
                items: [
                    {
                        title: 'Tagih Pelanggan',
                        href: collectorIndex(),
                        permission: 'collector.view',
                        keywords: [
                            'penagihan',
                            'nagih',
                            'kolektor',
                            'terima bayaran',
                            'keliling',
                        ],
                        description: 'Daftar pelanggan yang perlu ditagih',
                    },
                    {
                        title: 'Jadwal Penagihan',
                        href: collectorSchedule(),
                        permission: 'collector.view',
                        keywords: [
                            'kalender',
                            'jadwal tagih',
                            'gagal tagih',
                            'tagih ulang',
                            'agenda',
                        ],
                        description: 'Kalender siapa ditagih kapan',
                    },
                    {
                        title: 'Rekap & Setoran',
                        href: recap(),
                        permission: 'collector.recap',
                        keywords: [
                            'setor',
                            'setoran',
                            'kas kolektor',
                            'uang kolektor',
                            'deposit',
                        ],
                        description: 'Uang tunai yang dipegang kolektor',
                    },
                    {
                        title: 'Setoran',
                        href: collectorDepositsIndex(),
                        permission: [
                            'collector.submit_deposits',
                            'collector.receive_deposits',
                        ],
                        keywords: [
                            'setor',
                            'setoran',
                            'bukti transfer',
                            'verifikasi setoran',
                            'saldo kolektor',
                            'transfer ke bos',
                        ],
                        description:
                            'Setor uang ke kantor & verifikasi bukti transfer',
                    },
                    {
                        title: 'Pembagian Rute',
                        href: collectorListsIndex(),
                        permission: 'collector_lists.view',
                        keywords: [
                            'rute',
                            'pembagian wilayah',
                            'list penagihan',
                            'atur kolektor',
                        ],
                        description: 'Bagi client ke kolektor per rute',
                    },
                ],
            },
        ],
    },
    {
        label: 'Master Data',
        items: [
            {
                title: 'Data Client',
                href: clientsIndex(),
                icon: Users,
                permission: 'clients.view',
                keywords: [
                    'pelanggan',
                    'customer',
                    'member',
                    'pasang baru',
                    'import client',
                    'excel',
                    'berhenti',
                    'suspend',
                    'isolir',
                ],
                description: 'Semua data pelanggan',
            },
            {
                title: 'Pricelist',
                href: packagesIndex(),
                icon: Package,
                permission: 'packages.manage_all',
                keywords: ['paket', 'harga', 'tarif', 'mbps', 'kecepatan'],
                description: 'Paket internet & harga',
            },
            {
                title: 'Pengguna',
                href: usersIndex(),
                icon: UserCog,
                permission: 'users.view',
                keywords: ['user', 'akun', 'karyawan', 'staff', 'login'],
            },
            {
                title: 'Role & Hak Akses',
                href: rolesIndex(),
                icon: ShieldCheck,
                permission: 'roles.view',
                keywords: ['permission', 'izin', 'akses', 'jabatan'],
            },
            {
                title: 'Website',
                href: websiteEdit(),
                icon: Globe,
                permission: 'website.view',
                keywords: ['landing page', 'halaman depan', 'konten', 'logo'],
            },
        ],
    },
    {
        label: 'Developer',
        items: [
            {
                title: 'Developer Mode',
                href: errorLogsIndex(),
                icon: Code2,
                items: [
                    {
                        title: 'Error Log',
                        href: errorLogsIndex(),
                        permission: 'developer.error_logs',
                        keywords: ['bug', 'error', 'log'],
                    },
                    {
                        title: 'Laporan Error',
                        href: bugReportsIndex(),
                        permission: 'developer.bug_reports',
                        keywords: [
                            'bug report',
                            'laporan user',
                            'screenshot error',
                            'keluhan aplikasi',
                        ],
                        description: 'Error yang dilaporkan user',
                    },
                    {
                        title: 'User Impersonation',
                        href: impersonateIndex(),
                        permission: 'developer.impersonate',
                        keywords: ['login sebagai', 'masuk sebagai'],
                    },
                    ...(SHOW_GENIEACS_MENU
                        ? [
                              {
                                  title: 'GenieACS',
                                  href: genieAcsIndex(),
                                  permission: 'developer.genieacs',
                                  keywords: [
                                      'modem',
                                      'router',
                                      'acs',
                                      'tr-069',
                                      'cpe',
                                  ],
                              },
                          ]
                        : []),
                    {
                        title: 'Changelog',
                        href: changelogIndex(),
                        permission: 'developer.changelog',
                        keywords: ['update', 'versi', 'perubahan'],
                    },
                ],
            },
        ],
    },
];

const shortcuts: Shortcut[] = [
    // Inside the finance dashboard.
    {
        title: 'Laba Rugi',
        href: `${financeDashboard.url()}#laba-rugi`,
        parent: 'Finance Dashboard',
        group: 'Fitur',
        icon: PiggyBank,
        permission: 'finance.view',
        keywords: ['profit', 'untung', 'rugi', 'laba bersih', 'margin'],
    },
    {
        title: 'Posisi Keuangan Hari Ini',
        href: `${financeDashboard.url()}#posisi`,
        parent: 'Finance Dashboard',
        group: 'Fitur',
        icon: PiggyBank,
        permission: 'finance.view',
        keywords: ['piutang', 'utang komisi', 'kas kolektor', 'mrr', 'arpu'],
    },
    {
        title: 'Umur Piutang',
        href: `${financeDashboard.url()}#umur-piutang`,
        parent: 'Finance Dashboard',
        group: 'Fitur',
        icon: PiggyBank,
        permission: 'finance.view',
        keywords: ['aging', 'telat bayar', 'piutang macet'],
    },
    {
        title: 'Tunggakan Terbesar',
        href: `${financeDashboard.url()}#tunggakan`,
        parent: 'Finance Dashboard',
        group: 'Fitur',
        icon: PiggyBank,
        permission: 'finance.view',
        keywords: ['nunggak', 'pelanggan nunggak', 'top tunggakan'],
    },
    {
        title: 'Rekap Bulanan Keuangan',
        href: `${financeDashboard.url()}#rekap-bulanan`,
        parent: 'Finance Dashboard',
        group: 'Fitur',
        icon: PiggyBank,
        permission: 'finance.view',
        keywords: ['laporan bulanan', 'per bulan', 'tahunan'],
    },
    // Pre-filtered lists.
    {
        title: 'Tagihan Lewat Jatuh Tempo',
        href: invoices({ query: { due: 'overdue' } }),
        parent: 'Invoice',
        group: 'Fitur',
        icon: CreditCard,
        permission: 'invoices.view',
        keywords: ['nunggak', 'tunggakan', 'telat', 'menunggak', 'isolir'],
    },
    {
        title: 'Tagihan Belum Bayar',
        href: invoices({ query: { status: 'unpaid' } }),
        parent: 'Invoice',
        group: 'Fitur',
        icon: CreditCard,
        permission: 'invoices.view',
        keywords: ['piutang', 'belum lunas', 'unpaid'],
    },
    {
        title: 'Uang Tunai Belum Disetor',
        href: payments({ query: { deposit: 'held' } }),
        parent: 'Pembayaran',
        group: 'Fitur',
        icon: Wallet,
        permission: 'payments.view',
        keywords: ['kas kolektor', 'setoran', 'uang di kolektor'],
    },
    {
        title: 'Komisi Belum Dibayar',
        href: commissions({ query: { status: 'pending' } }),
        parent: 'Riwayat Komisi',
        group: 'Fitur',
        icon: Briefcase,
        permission: 'commissions.view',
        keywords: ['utang komisi', 'pending', 'komisi pending'],
    },
    // Account settings — every user has these.
    {
        title: 'Profil Saya',
        href: profileEdit(),
        parent: 'Pengaturan',
        group: 'Pengaturan',
        icon: Settings,
        keywords: ['nama', 'email', 'akun saya', 'hapus akun'],
    },
    {
        title: 'Keamanan & Password',
        href: securityEdit(),
        parent: 'Pengaturan',
        group: 'Pengaturan',
        icon: Settings,
        keywords: [
            'ganti password',
            'kata sandi',
            '2fa',
            'two factor',
            'otp',
            'passkey',
            'sidik jari',
        ],
    },
    {
        title: 'Tampilan',
        href: appearanceEdit(),
        parent: 'Pengaturan',
        group: 'Pengaturan',
        icon: Settings,
        keywords: ['tema', 'dark mode', 'mode gelap', 'warna', 'theme'],
    },
];

/**
 * The app's navigation, filtered to what the logged-in user may open: the
 * sidebar sections, and the flat list the global search looks through.
 */
export function useNavigation() {
    const { can, canAny, profiles } = usePermissions();

    function canSee(item: Visibility): boolean {
        if (item.hideIf && can(item.hideIf)) {
            return false;
        }

        if (item.profile && !profiles.value[item.profile]) {
            return false;
        }

        if (!item.permission) {
            return true;
        }

        return Array.isArray(item.permission)
            ? canAny(...item.permission)
            : can(item.permission);
    }

    /**
     * A group whose children are all filtered out disappears (and links to
     * its first visible child otherwise).
     */
    function filterItems(items: PermissionNavItem[]): PermissionNavItem[] {
        const result: PermissionNavItem[] = [];

        for (const item of items) {
            if (!canSee(item)) {
                continue;
            }

            if (item.items && item.items.length > 0) {
                const children = filterItems(item.items);

                if (children.length > 0) {
                    result.push({
                        ...item,
                        href: children[0].href,
                        items: children,
                    });
                }
            } else {
                result.push(item);
            }
        }

        return result;
    }

    /** Sidebar sections; a section with no items left is dropped. */
    const sections = computed(() =>
        sectionsDefinition
            .map((section) => ({
                label: section.label,
                items: filterItems(section.items) as NavItem[],
            }))
            .filter((section) => section.items.length > 0),
    );

    const searchEntries = computed<SearchEntry[]>(() => {
        const entries: SearchEntry[] = [];

        for (const section of sectionsDefinition) {
            for (const item of filterItems(section.items)) {
                const leaves = item.items?.length ? item.items : [item];

                for (const leaf of leaves) {
                    const isChild = leaf !== item;

                    entries.push({
                        id: `menu:${section.label}:${item.title}:${leaf.title}`,
                        // "Dashboard" alone is ambiguous under Finance.
                        title:
                            isChild && leaf.title === 'Dashboard'
                                ? `${item.title} Dashboard`
                                : leaf.title,
                        href: leaf.href,
                        group: 'Menu',
                        trail: isChild
                            ? `${section.label} › ${item.title}`
                            : section.label,
                        description: leaf.description,
                        keywords: [
                            ...(leaf.keywords ?? []),
                            ...(isChild ? [item.title] : []),
                        ],
                        icon: item.icon,
                    });
                }
            }
        }

        for (const shortcut of shortcuts) {
            if (!canSee(shortcut)) {
                continue;
            }

            entries.push({
                id: `shortcut:${shortcut.title}`,
                title: shortcut.title,
                href: shortcut.href,
                group: shortcut.group,
                trail: shortcut.parent,
                description: shortcut.description,
                keywords: shortcut.keywords ?? [],
                icon: shortcut.icon,
            });
        }

        return entries;
    });

    return { sections, searchEntries };
}
