/**
 * Shared Indonesian display formatters (Rupiah, dates). Pages and dialogs
 * import these instead of each keeping its own copy.
 */

/** `150000` → `Rp 150.000`. */
export function formatRupiah(amount: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(amount);
}

/** Billing period, e.g. `11, 2026` → `November 2026`. */
export function formatPeriod(month: number, year: number): string {
    return new Intl.DateTimeFormat('id-ID', {
        month: 'long',
        year: 'numeric',
    }).format(new Date(year, month - 1, 1));
}

/** ISO date string → `27 Nov 2026`. */
export function formatDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium' }).format(
        new Date(date),
    );
}
