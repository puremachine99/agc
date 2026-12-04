<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;

/**
 * Query-string parsing for server-side paginated tables (search, sort,
 * page size). Unknown or tampered values fall back to the defaults instead
 * of failing, since these come straight from the URL.
 */
trait ReadsTableQuery
{
    /**
     * The "Semua" (all rows) page size. Capped so one request can't load an
     * unbounded table; a list bigger than this still pages past it.
     */
    public const ALL_ROWS = 1000;

    /** @var list<int> */
    private array $perPageOptions = [10, 25, 50, 100, self::ALL_ROWS];

    private function perPage(Request $request, int $default = 25): int
    {
        $perPage = (int) $request->query('per_page', (string) $default);

        return in_array($perPage, $this->perPageOptions, true) ? $perPage : $default;
    }

    /**
     * The trimmed search text, or null when empty.
     */
    private function searchTerm(Request $request): ?string
    {
        $search = trim((string) $request->query('search', ''));

        return $search === '' ? null : mb_substr($search, 0, 100);
    }

    /**
     * A LIKE pattern matching the term anywhere, with LIKE wildcards in the
     * term itself escaped so "%" or "_" are searched literally.
     */
    private function likePattern(string $term): string
    {
        return '%'.addcslashes($term, '%_\\').'%';
    }

    /**
     * The requested sort column and direction. An unknown column falls back
     * to the default sort; a missing direction to the default direction.
     *
     * @param  list<string>  $allowed
     * @param  'asc'|'desc'  $defaultDirection
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    private function sorting(Request $request, array $allowed, string $defaultSort, string $defaultDirection = 'desc'): array
    {
        $sort = (string) $request->query('sort', $defaultSort);

        if (! in_array($sort, $allowed, true)) {
            return [$defaultSort, $defaultDirection];
        }

        $direction = $request->query('direction');

        return [$sort, in_array($direction, ['asc', 'desc'], true) ? $direction : $defaultDirection];
    }
}
