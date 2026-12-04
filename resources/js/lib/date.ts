/**
 * Indonesian date helpers. Dates travel to and from the server as ISO
 * `yyyy-mm-dd`; users see and type `dd/mm/yyyy`.
 */

/** `2026-11-25` or `2026-11-25T00:00:00Z` → `25/11/2026` ('' when invalid). */
export function formatDateId(date: string | null | undefined): string {
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(date ?? '');

    return match ? `${match[3]}/${match[2]}/${match[1]}` : '';
}

/** `25/11/2026` (also `25-11-2026`, `5/1/2026`) → `2026-11-25`, or null when not a real date. */
export function parseDateId(text: string): string | null {
    const match = /^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4})$/.exec(text.trim());

    if (!match) {
        return null;
    }

    const [day, month, year] = [
        Number(match[1]),
        Number(match[2]),
        Number(match[3]),
    ];
    const date = new Date(Date.UTC(year, month - 1, day));

    if (
        date.getUTCFullYear() !== year ||
        date.getUTCMonth() !== month - 1 ||
        date.getUTCDate() !== day
    ) {
        return null;
    }

    return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
}
