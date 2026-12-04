import { router } from '@inertiajs/vue3';

/**
 * After `npm run build` the old hashed chunks (e.g. `Index-m9RQMN9b.js`) are
 * gone, so a tab opened before the deploy fails to load the next page with
 * "Failed to fetch dynamically imported module". Recover by doing a full
 * page load of where the user was going, which pulls the new build.
 */

const RELOAD_KEY = 'stale-build-reload-at';

/** A second failure this soon after reloading means it isn't a stale tab. */
const LOOP_GUARD_MS = 15000;

const CHUNK_ERROR_PATTERN =
    /Failed to fetch dynamically imported module|error loading dynamically imported module|Importing a module script failed|Unable to preload CSS/i;

let pendingVisitUrl: string | null = null;
let isReloading = false;

function reloadWithFreshBuild(): boolean {
    if (isReloading) {
        return true;
    }

    const lastReload = Number(sessionStorage.getItem(RELOAD_KEY) ?? 0);

    if (Date.now() - lastReload < LOOP_GUARD_MS) {
        return false;
    }

    isReloading = true;
    sessionStorage.setItem(RELOAD_KEY, String(Date.now()));
    window.location.assign(pendingVisitUrl ?? window.location.href);

    return true;
}

export function isChunkLoadError(reason: unknown): boolean {
    const message =
        reason instanceof Error ? reason.message : String(reason ?? '');

    return CHUNK_ERROR_PATTERN.test(message);
}

export function installStaleBuildRecovery(): void {
    if (typeof window === 'undefined') {
        return;
    }

    router.on('before', (event) => {
        const url = (event as CustomEvent).detail?.visit?.url as
            URL | undefined;

        // Only page visits load a new page component; form posts redirect.
        pendingVisitUrl =
            url && (event as CustomEvent).detail?.visit?.method === 'get'
                ? url.href
                : null;
    });

    // Cleared once the new page rendered, i.e. its chunk loaded fine.
    router.on('navigate', () => {
        pendingVisitUrl = null;
    });

    // Vite fires this when a lazily imported chunk (or its CSS) can't load.
    window.addEventListener('vite:preloadError', (event) => {
        if (reloadWithFreshBuild()) {
            event.preventDefault();
        }
    });

    // Fallback for imports Vite doesn't wrap.
    window.addEventListener('unhandledrejection', (event) => {
        if (isChunkLoadError(event.reason) && reloadWithFreshBuild()) {
            event.preventDefault();
        }
    });
}
