/**
 * Server-side tables wait this long after the last keystroke before reloading,
 * long enough that a word typed at normal speed sends a single request.
 */
export const SERVER_SEARCH_DELAY_MS = 450;

/** Client-side tables wait this long before re-filtering their rows. */
export const CLIENT_SEARCH_DELAY_MS = 150;

/** Shared collator: much faster than calling localeCompare per comparison. */
export const sortCollator = new Intl.Collator('id');

/** Nested objects deeper than this are left out of the default search text. */
const MAX_DEPTH = 4;

function collectValues(value: unknown, parts: string[], depth: number): void {
    if (value === null || value === undefined || value === '') {
        return;
    }

    if (typeof value === 'object') {
        if (depth >= MAX_DEPTH) {
            return;
        }

        for (const nested of Object.values(value)) {
            collectValues(nested, parts, depth + 1);
        }

        return;
    }

    parts.push(String(value));
}

/**
 * Every value in a row (nested objects included), but not the field names:
 * typing "name" or "status" shouldn't match every row.
 */
export function valuesText(item: unknown): string {
    const parts: string[] = [];
    collectValues(item, parts, 0);

    return parts.join(' ');
}

/**
 * Lower-cased search text of a row, built once per row object instead of on
 * every keystroke. A reload brings new row objects, so it rebuilds then.
 */
export function cachedSearchText<T>(
    extractor: () => ((item: T) => string) | undefined,
): (item: T) => string {
    const cache = new WeakMap<object, string>();

    return (item: T): string => {
        const key = item as unknown as object;
        let text = cache.get(key);

        if (text === undefined) {
            text = (extractor() ?? valuesText)(item).toLowerCase();
            cache.set(key, text);
        }

        return text;
    };
}
