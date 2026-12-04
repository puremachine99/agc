/**
 * Client-side mirror of App\Services\SplitterChain, used to preview a
 * box's splitter chain while it is being edited. The server recalculates
 * (and stores) the authoritative values on save.
 */

export type Splitter = {
    key: string;
    ratio: string;
    from: string | null;
};

export type SplitterOutputRole = 'client' | 'pass' | 'split';

export type SplitterOutput = {
    output: string;
    power: number | null;
    role: SplitterOutputRole;
};

export type SplitterPower = Splitter & {
    input: number | null;
    loss: (number | null)[];
    outputs: SplitterOutput[];
};

export type SplitterLossConfig = {
    splitterRatioOptions: string[];
    splitterPlcOptions: string[];
    splitterRatioLossDb: Record<string, number>;
    tapExcessLossDb: number;
    cableLossDbPerKm: number;
    connectorLossDb: number;
    spliceLossDb: number;
    boxConnectorCount: number;
    boxSpliceCount: number;
    clientConnectorCount: number;
    clientSpliceCount: number;
    powerThresholds: PowerThresholds;
    measurementToleranceDb: number;
};

export type PowerThresholds = {
    goodMinDbm: number;
    warningMinDbm: number;
    overloadMaxDbm: number;
};

export type PowerStatus = 'good' | 'warning' | 'low' | 'overload' | 'unknown';

export type ChainResult = {
    splitters: SplitterPower[];
    outputDb: number | null;
    nextDb: number | null;
    clientOutputs: string[];
};

function round2(value: number): number {
    return Math.round(value * 100) / 100;
}

export function isTap(ratio: string, config: SplitterLossConfig): boolean {
    return config.splitterPlcOptions.includes(ratio);
}

export function outputLosses(
    ratio: string,
    config: SplitterLossConfig,
): (number | null)[] {
    if (isTap(ratio, config)) {
        const [a, b] = ratio.split(':').map(Number);
        const leg = (percent: number) =>
            percent > 0
                ? round2(
                      -10 * Math.log10(percent / 100) + config.tapExcessLossDb,
                  )
                : null;

        return [leg(Math.min(a, b)), leg(Math.max(a, b))];
    }

    if (config.splitterRatioOptions.includes(ratio)) {
        const count = Number(ratio.split(':')[1]);

        return Array.from(
            { length: count },
            () => config.splitterRatioLossDb[ratio] ?? null,
        );
    }

    return [];
}

/** Output names ("A.1", "A.2", …) of one splitter. */
export function outputNames(
    splitter: Splitter,
    config: SplitterLossConfig,
): string[] {
    return outputLosses(splitter.ratio, config).map(
        (_, index) => `${splitter.key}.${index + 1}`,
    );
}

export function outputLabel(
    output: string,
    splitters: Splitter[],
    config: SplitterLossConfig,
): string {
    const [key, number] = output.split('.');
    const splitter = splitters.find((s) => s.key === key);

    if (!splitter || !isTap(splitter.ratio, config)) {
        return output;
    }

    const [a, b] = splitter.ratio.split(':').map(Number);
    const percent = number === '1' ? Math.min(a, b) : Math.max(a, b);

    return `${output} (${percent}%)`;
}

export function nextSplitterKey(splitters: Splitter[]): string {
    for (let index = 0; index < 26 * 27; index++) {
        const key =
            index < 26
                ? String.fromCharCode(65 + index)
                : String.fromCharCode(64 + Math.floor(index / 26)) +
                  String.fromCharCode(65 + (index % 26));

        if (!splitters.some((s) => s.key === key)) {
            return key;
        }
    }

    return 'ZZ';
}

export function computeChain(
    inputDb: number | null,
    splitters: Splitter[],
    config: SplitterLossConfig,
): ChainResult {
    const consumed = new Set(
        splitters.map((s) => s.from).filter((f): f is string => f !== null),
    );
    const feedsSplitter = new Set([...consumed].map((o) => o.split('.')[0]));
    const powers = new Map<string, number | null>();
    const clientOutputs: string[] = [];
    const clientPowers: number[] = [];
    const passPowers: number[] = [];

    const result = splitters.map((splitter): SplitterPower => {
        const input =
            splitter.from === null
                ? inputDb
                : (powers.get(splitter.from) ?? null);
        const losses = outputLosses(splitter.ratio, config);
        const tap = isTap(splitter.ratio, config);

        const outputs = losses.map((loss, index): SplitterOutput => {
            const name = `${splitter.key}.${index + 1}`;
            const power =
                input !== null && loss !== null ? round2(input - loss) : null;
            powers.set(name, power);

            const role: SplitterOutputRole = consumed.has(name)
                ? 'split'
                : (tap && index === 1) || feedsSplitter.has(splitter.key)
                  ? 'pass'
                  : 'client';

            if (role === 'client') {
                clientOutputs.push(name);

                if (power !== null) {
                    clientPowers.push(power);
                }
            }

            if (role === 'pass' && power !== null) {
                passPowers.push(power);
            }

            return { output: name, power, role };
        });

        return { ...splitter, input, loss: losses, outputs };
    });

    return {
        splitters: result,
        outputDb:
            splitters.length === 0
                ? inputDb
                : clientPowers.length > 0
                  ? Math.min(...clientPowers)
                  : null,
        nextDb: passPowers.length > 0 ? Math.max(...passPowers) : null,
        clientOutputs,
    };
}

export function powerAt(
    splitterPowers: SplitterPower[] | null,
    output: string | null,
): number | null {
    if (!splitterPowers || !output) {
        return null;
    }

    for (const splitter of splitterPowers) {
        const match = splitter.outputs.find((o) => o.output === output);

        if (match) {
            return match.power;
        }
    }

    return null;
}

export function clientOutputsOf(
    splitterPowers: SplitterPower[] | null,
): string[] {
    return (splitterPowers ?? []).flatMap((s) =>
        s.outputs.filter((o) => o.role === 'client').map((o) => o.output),
    );
}

export function cableLossDb(
    meters: number | null,
    config: SplitterLossConfig,
): number {
    return meters && meters > 0
        ? round2((meters / 1000) * config.cableLossDbPerKm)
        : 0;
}

/** Loss of a number of connectors and fusion splices. */
export function jointLossDb(
    connectors: number,
    splices: number,
    config: SplitterLossConfig,
): number {
    return round2(
        Math.max(0, connectors) * config.connectorLossDb +
            Math.max(0, splices) * config.spliceLossDb,
    );
}

/** Connector + splice loss at a box entry; null counts use the defaults. */
export function boxJointLossDb(
    connectorCount: number | null,
    spliceCount: number | null,
    config: SplitterLossConfig,
): number {
    return jointLossDb(
        connectorCount ?? config.boxConnectorCount,
        spliceCount ?? config.boxSpliceCount,
        config,
    );
}

/**
 * Power reaching a box's first splitter: source power minus feeder cable
 * and the connectors/splices at the box entry. Mirrors
 * PonCascadeService::boxInputDb().
 */
export function boxInputDb(
    sourceDb: number | null,
    feederCableM: number | null,
    connectorCount: number | null,
    spliceCount: number | null,
    config: SplitterLossConfig,
): number | null {
    return sourceDb === null
        ? null
        : round2(
              sourceDb -
                  cableLossDb(feederCableM, config) -
                  boxJointLossDb(connectorCount, spliceCount, config),
          );
}

/**
 * Classify a power level against the configured thresholds. Mirrors
 * PonCalculator::powerStatus(). ODC outputs skip the overload check since
 * they are naturally strong.
 */
export function powerStatus(
    powerDb: number | null,
    config: SplitterLossConfig,
    checkOverload = true,
): PowerStatus {
    if (powerDb === null) {
        return 'unknown';
    }

    const t = config.powerThresholds;

    if (checkOverload && powerDb > t.overloadMaxDbm) {
        return 'overload';
    }

    if (powerDb >= t.goodMinDbm) {
        return 'good';
    }

    return powerDb >= t.warningMinDbm ? 'warning' : 'low';
}

/** Whether a status needs attention (shown in the summary / form warning). */
export function isProblemStatus(status: PowerStatus): boolean {
    return status === 'low' || status === 'overload';
}

/**
 * Power at a client's ONT for one ODP port: the port's splitter output
 * (or the ODP's output) minus drop cable and client connector/splice loss.
 * Mirrors PonCascadeService::recalculatePort().
 */
export function portFinalPowerDb(
    splitterPowers: SplitterPower[] | null,
    odpOutputDb: number | null,
    portNumber: number,
    cableUsedM: number | null,
    config: SplitterLossConfig,
): number | null {
    return portPowerBreakdown(
        splitterPowers,
        odpOutputDb,
        portNumber,
        cableUsedM,
        config,
    ).finalDb;
}

export type PortPowerBreakdown = {
    /** Splitter output the port maps to ("B.3"), null when unmapped. */
    output: string | null;
    /** The splitter that output belongs to, for showing its ratio/input. */
    splitter: SplitterPower | null;
    baseDb: number | null;
    cableM: number | null;
    cableLossDb: number;
    jointLossDb: number;
    finalDb: number | null;
};

/**
 * Every step of the client power calculation for one ODP port, so the UI
 * can show how the final figure was reached. Mirrors
 * PonCascadeService::clientPower().
 */
export function portPowerBreakdown(
    splitterPowers: SplitterPower[] | null,
    odpOutputDb: number | null,
    portNumber: number,
    cableUsedM: number | null,
    config: SplitterLossConfig,
): PortPowerBreakdown {
    const output = clientOutputsOf(splitterPowers)[portNumber - 1] ?? null;
    const splitter =
        (splitterPowers ?? []).find((s) =>
            s.outputs.some((o) => o.output === output),
        ) ?? null;
    const baseDb = powerAt(splitterPowers, output) ?? odpOutputDb;
    const cableLoss = cableLossDb(cableUsedM, config);
    const jointLoss = jointLossDb(
        config.clientConnectorCount,
        config.clientSpliceCount,
        config,
    );

    return {
        output,
        splitter,
        baseDb,
        cableM: cableUsedM,
        cableLossDb: cableLoss,
        jointLossDb: jointLoss,
        finalDb:
            baseDb === null ? null : round2(baseDb - cableLoss - jointLoss),
    };
}

export type SplitterPreset = {
    id: string;
    label: string;
    description: string;
    splitters: Splitter[];
};

/** One-click splitter layouts offered in the simple form mode. */
export const SPLITTER_PRESETS: SplitterPreset[] = [
    {
        id: 'odp-1-8',
        label: 'ODP 1:8',
        description: '1 splitter 1:8, 8 port client',
        splitters: [{ key: 'A', ratio: '1:8', from: null }],
    },
    {
        id: 'odp-1-16',
        label: 'ODP 1:16',
        description: '1 splitter 1:16, 16 port client',
        splitters: [{ key: 'A', ratio: '1:16', from: null }],
    },
    {
        id: 'odc-1-4-1-8',
        label: 'ODC 1:4 → 1:8',
        description: '1:4 lalu tiap output ke 1:8, total 32 port',
        splitters: [
            { key: 'A', ratio: '1:4', from: null },
            { key: 'B', ratio: '1:8', from: 'A.1' },
            { key: 'C', ratio: '1:8', from: 'A.2' },
            { key: 'D', ratio: '1:8', from: 'A.3' },
            { key: 'E', ratio: '1:8', from: 'A.4' },
        ],
    },
    {
        id: 'tap-20-80-1-8',
        label: 'Tap 20:80 → 1:8',
        description: '20% ke 1:8 (8 port), 80% lanjut ke box berikutnya',
        splitters: [
            { key: 'A', ratio: '20:80', from: null },
            { key: 'B', ratio: '1:8', from: 'A.1' },
        ],
    },
];

/** Presets whose ratios all exist in the configured splitter options. */
export function availablePresets(config: SplitterLossConfig): SplitterPreset[] {
    const ratios = new Set([
        ...config.splitterRatioOptions,
        ...config.splitterPlcOptions,
    ]);

    return SPLITTER_PRESETS.filter((preset) =>
        preset.splitters.every((splitter) => ratios.has(splitter.ratio)),
    );
}

/** The preset a splitter chain is identical to, if any. */
export function matchingPreset(
    splitters: Splitter[],
    config: SplitterLossConfig,
): SplitterPreset | null {
    const signature = (list: Splitter[]) =>
        list.map((s) => `${s.key}|${s.ratio}|${s.from ?? ''}`).join(',');
    const current = signature(splitters);

    return (
        availablePresets(config).find(
            (preset) => signature(preset.splitters) === current,
        ) ?? null
    );
}

/**
 * Measured minus simulated power (dB), and whether the gap is larger than
 * the configured tolerance. Null when either value is missing.
 */
export function measurementDeviation(
    measuredDb: number | null,
    simulatedDb: number | null,
    config: SplitterLossConfig,
): { diff: number; exceeds: boolean } | null {
    if (measuredDb === null || simulatedDb === null) {
        return null;
    }

    const diff = round2(measuredDb - simulatedDb);

    return { diff, exceeds: Math.abs(diff) > config.measurementToleranceDb };
}
