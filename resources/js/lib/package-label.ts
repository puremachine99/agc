import { formatRupiah } from '@/lib/format';

type PackageLike = {
    name: string;
    speed_mbps: number | null;
};

/**
 * "Paket · kecepatan", skipping the speed when the package name already says
 * it — package names are usually just "15 Mbps", so the label would read
 * "15 Mbps · 15 Mbps" otherwise.
 */
export function packageLabel(pkg: PackageLike): string {
    if (!pkg.speed_mbps) {
        return pkg.name;
    }

    const speed = `${pkg.speed_mbps} Mbps`;
    const compact = (text: string) => text.replace(/\s+/g, '').toLowerCase();

    return compact(pkg.name).includes(compact(speed))
        ? pkg.name
        : `${pkg.name} · ${speed}`;
}

/** One Mbps and one Rupiah figure, e.g. "15 Mbps · Rp 110.000". */
export function packageSummary(pkg: PackageLike & { price: number }): string {
    return `${packageLabel(pkg)} · ${formatRupiah(Number(pkg.price))}`;
}
