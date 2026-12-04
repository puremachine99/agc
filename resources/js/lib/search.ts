/**
 * Ranking for the global search: a forgiving, keyword-aware match over a
 * small in-memory list (menus, features, settings) — no index needed.
 */

export type Rankable = {
    title: string;
    keywords: string[];
    trail: string;
    description?: string;
};

/** Lowercase, accents stripped and whitespace collapsed. */
export function normalizeSearchText(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/\s+/g, ' ')
        .trim();
}

function startsAnyWord(text: string, token: string): boolean {
    return text.split(/[\s›/&(),.-]+/).some((word) => word.startsWith(token));
}

/** How well one query word matches an entry; 0 means not at all. */
function tokenScore(entry: Rankable, token: string): number {
    const title = normalizeSearchText(entry.title);

    if (title.startsWith(token)) {
        return 100;
    }

    if (startsAnyWord(title, token)) {
        return 85;
    }

    let best = title.includes(token) ? 60 : 0;

    for (const raw of entry.keywords) {
        const keyword = normalizeSearchText(raw);

        if (keyword === token) {
            best = Math.max(best, 80);
        } else if (keyword.startsWith(token)) {
            best = Math.max(best, 70);
        } else if (startsAnyWord(keyword, token)) {
            best = Math.max(best, 55);
        } else if (token.length >= 3 && keyword.includes(token)) {
            best = Math.max(best, 40);
        }
    }

    const context = normalizeSearchText(
        `${entry.trail} ${entry.description ?? ''}`,
    );

    if (best === 0 && startsAnyWord(context, token)) {
        best = 20;
    }

    return best;
}

/**
 * Score an entry against the whole query. Every word must match somewhere
 * (title, keyword or menu trail), so "komisi belum" narrows instead of
 * widening; a whole-phrase hit on the title or a keyword ranks higher.
 */
export function scoreEntry(entry: Rankable, query: string): number {
    const normalized = normalizeSearchText(query);
    const tokens = normalized.split(' ').filter(Boolean);

    if (tokens.length === 0) {
        return 0;
    }

    let total = 0;

    for (const token of tokens) {
        const score = tokenScore(entry, token);

        if (score === 0) {
            return 0;
        }

        total += score;
    }

    const title = normalizeSearchText(entry.title);

    if (title === normalized) {
        total += 60;
    } else if (
        tokens.length > 1 &&
        (title.includes(normalized) ||
            entry.keywords.some((keyword) =>
                normalizeSearchText(keyword).includes(normalized),
            ))
    ) {
        total += 40;
    }

    return total / tokens.length;
}

/** Entries matching the query, best first; ties keep the menu order. */
export function rankEntries<T extends Rankable>(
    entries: T[],
    query: string,
    limit = 20,
): T[] {
    return entries
        .map((entry, index) => ({
            entry,
            index,
            score: scoreEntry(entry, query),
        }))
        .filter((result) => result.score > 0)
        .sort((a, b) => b.score - a.score || a.index - b.index)
        .slice(0, limit)
        .map((result) => result.entry);
}

/**
 * Split a title into plain and highlighted parts for the query words it
 * contains, for bolding the match in the results list.
 */
export function highlightParts(
    text: string,
    query: string,
): { text: string; match: boolean }[] {
    const tokens = normalizeSearchText(query).split(' ').filter(Boolean);
    const lower = normalizeSearchText(text);

    // normalizeSearchText keeps the length of plain titles, so indexes line
    // up; fall back to no highlight if a title ever changes length.
    if (tokens.length === 0 || lower.length !== text.length) {
        return [{ text, match: false }];
    }

    const marked = new Array<boolean>(text.length).fill(false);

    for (const token of tokens) {
        let from = 0;
        let at = lower.indexOf(token, from);

        while (at !== -1) {
            marked.fill(true, at, at + token.length);
            from = at + token.length;
            at = lower.indexOf(token, from);
        }
    }

    const parts: { text: string; match: boolean }[] = [];

    for (let index = 0; index < text.length; index++) {
        const last = parts[parts.length - 1];

        if (last && last.match === marked[index]) {
            last.text += text[index];
        } else {
            parts.push({ text: text[index], match: marked[index] });
        }
    }

    return parts;
}
