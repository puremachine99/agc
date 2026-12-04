/**
 * The page size a server-side table sends for "Semua" (all rows). Must match
 * ReadsTableQuery::ALL_ROWS on the server, which caps it.
 */
export const SERVER_ALL_ROWS = 1000;

export type PageSize = number | 'all';

/** Page sizes a server-side table offers. */
export const SERVER_PAGE_SIZES: PageSize[] = [10, 25, 50, 100, 'all'];

/** The server's per_page as the size picker shows it. */
export function pageSizeFromServer(perPage: number): PageSize {
    return perPage >= SERVER_ALL_ROWS ? 'all' : perPage;
}

/** The picker's choice as the per_page sent to the server. */
export function pageSizeToServer(size: PageSize): number {
    return size === 'all' ? SERVER_ALL_ROWS : size;
}
