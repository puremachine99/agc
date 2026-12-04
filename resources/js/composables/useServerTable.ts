import { router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import type { TableQueryChange } from '@/types';

type QueryValue = string | number | null;

type ServerTableOptions<F extends Record<string, QueryValue>> = {
    /** The page URL the table reloads. */
    url: string;
    /** The filters the server applied to the current response. */
    filters: F;
    /** The page the server returned. */
    page: number;
    /** Values left out of the URL because the server already defaults to them. */
    defaults: Partial<F>;
    /** Props to reload; the rest of the page's props are kept as they are. */
    only: string[];
};

/**
 * Query state of a server-side paginated table: holds the current filters,
 * search, sort and page, and reloads just the table props whenever one of
 * them changes. Changing anything but the page goes back to page 1.
 */
export function useServerTable<F extends Record<string, QueryValue>>(
    options: ServerTableOptions<F>,
) {
    const query = reactive({ ...options.filters, page: options.page }) as F & {
        page: number;
    };
    const loading = ref(false);

    function toParams(): Record<string, string | number> {
        const params: Record<string, string | number> = {};

        for (const [key, value] of Object.entries(query)) {
            const isDefault =
                value === null ||
                value === '' ||
                value === 'all' ||
                (key === 'page' && value === 1) ||
                options.defaults[key] === value;

            if (!isDefault) {
                params[key] = value as string | number;
            }
        }

        return params;
    }

    function update(changes: Partial<F> | TableQueryChange): void {
        Object.assign(query, changes);

        if (!('page' in changes)) {
            query.page = 1;
        }

        router.get(options.url, toParams(), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: options.only,
            onStart: () => (loading.value = true),
            onFinish: () => (loading.value = false),
        });
    }

    return { query, loading, update };
}
