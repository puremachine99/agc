type HierarchySales = { id: number; parent_sales_id: number | null };

/**
 * Split a flat sales list into kepala rows and their referrals, for tables
 * that show referrals as sub-rows under their kepala. A referral whose kepala
 * isn't in the list stays a top-level row, so nobody disappears.
 */
export function groupSalesByKepala<T extends HierarchySales>(
    sales: T[],
): { roots: T[]; referralsOf: (kepala: T) => T[] } {
    const ids = new Set(sales.map((sale) => sale.id));
    const children = new Map<number, T[]>();

    for (const sale of sales) {
        if (sale.parent_sales_id !== null && ids.has(sale.parent_sales_id)) {
            children.set(sale.parent_sales_id, [
                ...(children.get(sale.parent_sales_id) ?? []),
                sale,
            ]);
        }
    }

    return {
        roots: sales.filter(
            (sale) =>
                sale.parent_sales_id === null || !ids.has(sale.parent_sales_id),
        ),
        referralsOf: (kepala) => children.get(kepala.id) ?? [],
    };
}
