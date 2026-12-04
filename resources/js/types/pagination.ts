/** The meta fields of a Laravel LengthAwarePaginator. */
export type PaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

/** A Laravel LengthAwarePaginator as serialized to JSON. */
export type Paginated<T> = PaginationMeta & {
    data: T[];
};

export type SortDirection = 'asc' | 'desc';

/** A change to a server-side table's query, emitted by DataTable/DataGrid. */
export type TableQueryChange = {
    page?: number;
    per_page?: number;
    sort?: string;
    direction?: SortDirection;
    search?: string;
};
