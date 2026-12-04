/**
 * Round axis ticks (0 → a "nice" max in 4 steps) so gridlines land on
 * readable values like 0, 250rb, 500rb, 750rb, 1jt instead of raw data.
 */
export function niceTicks(max: number, count = 4): number[] {
    if (max <= 0) {
        return [0];
    }

    const rawStep = max / count;
    const magnitude = 10 ** Math.floor(Math.log10(rawStep));
    const step =
        [1, 2, 2.5, 5, 10]
            .map((factor) => factor * magnitude)
            .find((candidate) => candidate >= rawStep) ?? 10 * magnitude;

    return Array.from({ length: count + 1 }, (_, index) => index * step);
}

/** Short Indonesian axis labels: 1.500.000 → "1,5 jt", 250.000 → "250 rb". */
export function compactNumber(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(value);
}
