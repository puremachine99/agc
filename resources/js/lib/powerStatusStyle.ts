import type { PowerStatus, PowerThresholds } from '@/lib/splitterChain';

/** Colours and labels for each power status (badges, text, diagram lines). */
export const powerStatusStyle: Record<
    PowerStatus,
    { badge: string; text: string; stroke: string; label: string }
> = {
    good: {
        badge: 'border-green-600 bg-green-100 text-green-800 dark:bg-green-950 dark:text-green-300',
        text: 'text-green-700 dark:text-green-400',
        stroke: '#16a34a',
        label: 'Baik',
    },
    warning: {
        badge: 'border-amber-500 bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
        text: 'text-amber-700 dark:text-amber-400',
        stroke: '#f59e0b',
        label: 'Waspada',
    },
    low: {
        badge: 'border-red-600 bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
        text: 'text-red-700 dark:text-red-400',
        stroke: '#dc2626',
        label: 'Buruk (terlalu lemah)',
    },
    overload: {
        badge: 'border-red-600 bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
        text: 'text-red-700 dark:text-red-400',
        stroke: '#dc2626',
        label: 'Terlalu kuat',
    },
    unknown: {
        badge: '',
        text: '',
        stroke: '#94a3b8',
        label: '-',
    },
};

/** Explanation shown when a power level falls outside the thresholds. */
export function powerWarningText(
    label: string,
    powerDb: number | null,
    status: PowerStatus,
    thresholds: PowerThresholds,
): string | null {
    switch (status) {
        case 'low':
            return `${label} ${powerDb} dBm di bawah batas ${thresholds.warningMinDbm} dBm (buruk).`;
        case 'warning':
            return `${label} ${powerDb} dBm di antara ${thresholds.goodMinDbm} dan ${thresholds.warningMinDbm} dBm (waspada).`;
        case 'overload':
            return `${label} ${powerDb} dBm di atas ${thresholds.overloadMaxDbm} dBm (terlalu kuat, perlu attenuator).`;
        default:
            return null;
    }
}
