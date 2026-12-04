import { router } from '@inertiajs/vue3';

/**
 * Keeps the last few things that went wrong in the browser (JS errors,
 * console errors, failed requests) and where the user navigated, so a
 * "Laporkan Error" report can carry them without the user doing anything.
 */

type DebugEvent = {
    type: 'error' | 'rejection' | 'console' | 'http' | 'network';
    message: string;
    detail?: string;
    at: string;
};

type Navigation = { url: string; at: string };

const MAX_EVENTS = 20;
const MAX_NAVIGATIONS = 10;
const MAX_TEXT = 2000;

const events: DebugEvent[] = [];
const navigations: Navigation[] = [];
let isInstalled = false;

function truncate(value: unknown): string {
    let text: string;

    if (value instanceof Error) {
        text = `${value.name}: ${value.message}`;
    } else if (typeof value === 'string') {
        text = value;
    } else {
        try {
            text = JSON.stringify(value);
        } catch {
            text = String(value);
        }
    }

    return text.length > MAX_TEXT ? `${text.slice(0, MAX_TEXT)}…` : text;
}

function push<T>(list: T[], item: T, max: number): void {
    list.push(item);

    if (list.length > max) {
        list.shift();
    }
}

function record(event: Omit<DebugEvent, 'at'>): void {
    push(events, { ...event, at: new Date().toISOString() }, MAX_EVENTS);
}

export function installDebugCapture(): void {
    if (isInstalled || typeof window === 'undefined') {
        return;
    }

    isInstalled = true;

    window.addEventListener('error', (event) => {
        record({
            type: 'error',
            message: truncate(event.error ?? event.message),
            detail: truncate(
                [
                    event.filename &&
                        `${event.filename}:${event.lineno}:${event.colno}`,
                    event.error instanceof Error ? event.error.stack : '',
                ]
                    .filter(Boolean)
                    .join('\n'),
            ),
        });
    });

    window.addEventListener('unhandledrejection', (event) => {
        record({
            type: 'rejection',
            message: truncate(event.reason),
            detail:
                event.reason instanceof Error
                    ? truncate(event.reason.stack ?? '')
                    : undefined,
        });
    });

    const originalConsoleError = console.error.bind(console);

    console.error = (...args: unknown[]) => {
        record({
            type: 'console',
            message: truncate(args.map((arg) => truncate(arg)).join(' ')),
        });
        originalConsoleError(...args);
    };

    router.on('httpException', (event) => {
        const response = (event as CustomEvent).detail?.response;

        record({
            type: 'http',
            message: `HTTP ${response?.status ?? '?'}`,
            detail: truncate(response?.data ?? ''),
        });
    });

    router.on('networkError', (event) => {
        record({
            type: 'network',
            message: truncate(
                (event as CustomEvent).detail?.exception ?? 'Network error',
            ),
        });
    });

    push(
        navigations,
        { url: window.location.href, at: new Date().toISOString() },
        MAX_NAVIGATIONS,
    );

    router.on('navigate', () => {
        push(
            navigations,
            { url: window.location.href, at: new Date().toISOString() },
            MAX_NAVIGATIONS,
        );
    });
}

/** Everything about the browser that helps reproduce a reported error. */
export function collectDebugContext(): Record<string, unknown> {
    const nav = window.navigator as Navigator & {
        connection?: { effectiveType?: string; downlink?: number };
        deviceMemory?: number;
    };

    return {
        reported_at: new Date().toISOString(),
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        language: nav.language,
        platform: nav.platform,
        online: nav.onLine,
        connection: nav.connection
            ? {
                  type: nav.connection.effectiveType,
                  downlink: nav.connection.downlink,
              }
            : null,
        device_memory_gb: nav.deviceMemory ?? null,
        touch: nav.maxTouchPoints > 0,
        viewport: `${window.innerWidth}x${window.innerHeight}`,
        screen: `${window.screen.width}x${window.screen.height}`,
        pixel_ratio: window.devicePixelRatio,
        color_scheme: document.documentElement.classList.contains('dark')
            ? 'dark'
            : 'light',
        color_theme: document.documentElement.dataset.theme ?? null,
        referrer: document.referrer || null,
        title: document.title,
        standalone: window.matchMedia('(display-mode: standalone)').matches,
        recent_navigations: [...navigations],
        recent_errors: [...events],
    };
}
