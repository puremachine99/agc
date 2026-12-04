<?php

namespace App\Services;

/**
 * Multi-stage splitter layout inside a single ODC/ODP box.
 *
 * A box holds an ordered list of splitters. Each splitter is fed either by
 * the box input (`from` = null) or by one output of an earlier splitter
 * (`from` = "A.1"). Two kinds are supported, inferred from the ratio:
 * - balanced PLC "1:N"  → outputs 1..N, each loses the configured ratio loss.
 * - uneven tap "X:Y"    → output 1 = small leg, output 2 = large leg.
 *
 * Outputs that aren't feeding another splitter are "free" and classified as:
 * - client: free outputs of a last-stage splitter (and a tap's small leg) —
 *   these are the box's physical client ports, numbered in order.
 * - pass: free outputs of a splitter that also feeds another splitter, and a
 *   tap's large leg — these carry signal on to the next ODC/ODP.
 *
 * @phpstan-type Splitter array{key: string, ratio: string, from: string|null}
 * @phpstan-type SplitterOutput array{output: string, power: float|null, role: 'client'|'pass'|'split'}
 * @phpstan-type SplitterPower array{key: string, ratio: string, from: string|null, input: float|null, loss: list<float|null>, outputs: list<SplitterOutput>}
 */
class SplitterChain
{
    public const KEY_PATTERN = '/^[A-Z]{1,2}$/';

    public const OUTPUT_PATTERN = '/^[A-Z]{1,2}\.\d{1,2}$/';

    public static function isTap(string $ratio): bool
    {
        return in_array($ratio, config('pon.splitter_plc_options'), true);
    }

    public static function isBalanced(string $ratio): bool
    {
        return in_array($ratio, config('pon.splitter_ratio_options'), true);
    }

    public static function isValidRatio(string $ratio): bool
    {
        return self::isTap($ratio) || self::isBalanced($ratio);
    }

    /**
     * Loss (dB) for each output of one splitter, in output order.
     *
     * @return list<float|null>
     */
    public static function outputLosses(string $ratio): array
    {
        if (self::isTap($ratio)) {
            return [PonCalculator::tapLossDb($ratio, 'small'), PonCalculator::tapLossDb($ratio, 'large')];
        }

        if (self::isBalanced($ratio)) {
            $count = (int) explode(':', $ratio)[1];

            return array_fill(0, $count, PonCalculator::ratioLossDb($ratio));
        }

        return [];
    }

    /**
     * Build a chain from the legacy single-field layout ("Splitter PLC" tap +
     * "Splitter Ratio"), including free-text values like "1:2 → 1:4 (lokal)"
     * or "20:80 tap → 1:8": every ratio found is chained onto output 1 (the
     * small leg, for a tap) of the previous splitter.
     *
     * @return list<Splitter>
     */
    public static function fromLegacy(?string $splitterRatio, ?string $splitterPlc): array
    {
        $ratios = [];

        if ($splitterPlc) {
            $ratios[] = $splitterPlc;
        }

        if ($splitterRatio) {
            preg_match_all('/\d+\s*:\s*\d+/', $splitterRatio, $matches);
            $ratios = [...$ratios, ...array_map(fn (string $r) => preg_replace('/\s+/', '', $r), $matches[0])];
        }

        $ratios = array_values(array_filter($ratios, fn (string $r) => self::isValidRatio($r)));

        $splitters = [];
        foreach ($ratios as $index => $ratio) {
            $splitters[] = [
                'key' => self::keyFor($index),
                'ratio' => $ratio,
                'from' => $index === 0 ? null : self::keyFor($index - 1).'.1',
            ];
        }

        return $splitters;
    }

    public static function keyFor(int $index): string
    {
        return $index < 26 ? chr(65 + $index) : chr(64 + intdiv($index, 26)).chr(65 + $index % 26);
    }

    /**
     * Run the input power through the chain.
     *
     * @param  list<Splitter>  $splitters
     * @return array{splitters: list<SplitterPower>, output_db: float|null, next_db: float|null, client_outputs: list<string>}
     */
    public static function compute(?float $inputDb, array $splitters): array
    {
        $consumed = [];
        foreach ($splitters as $splitter) {
            if ($splitter['from'] !== null) {
                $consumed[$splitter['from']] = true;
            }
        }

        $feedsSplitter = [];
        foreach (array_keys($consumed) as $output) {
            $feedsSplitter[explode('.', $output)[0]] = true;
        }

        $powers = [];
        $result = [];
        $clientOutputs = [];
        $clientPowers = [];
        $passPowers = [];

        foreach ($splitters as $splitter) {
            $input = $splitter['from'] === null ? $inputDb : ($powers[$splitter['from']] ?? null);
            $losses = self::outputLosses($splitter['ratio']);
            $isTap = self::isTap($splitter['ratio']);
            $outputs = [];

            foreach ($losses as $index => $loss) {
                $name = $splitter['key'].'.'.($index + 1);
                $power = ($input !== null && $loss !== null) ? round($input - $loss, 2) : null;
                $powers[$name] = $power;

                $role = match (true) {
                    isset($consumed[$name]) => 'split',
                    $isTap && $index === 1, isset($feedsSplitter[$splitter['key']]) => 'pass',
                    default => 'client',
                };

                if ($role === 'client') {
                    $clientOutputs[] = $name;
                    $clientPowers[] = $power;
                }

                if ($role === 'pass') {
                    $passPowers[] = $power;
                }

                $outputs[] = ['output' => $name, 'power' => $power, 'role' => $role];
            }

            $result[] = [
                'key' => $splitter['key'],
                'ratio' => $splitter['ratio'],
                'from' => $splitter['from'],
                'input' => $input,
                'loss' => $losses,
                'outputs' => $outputs,
            ];
        }

        $known = fn (array $values) => array_values(array_filter($values, fn ($v) => $v !== null));

        $outputDb = $splitters === []
            ? $inputDb
            : ($known($clientPowers) !== [] ? min($known($clientPowers)) : null);

        $nextDb = $known($passPowers) !== [] ? max($known($passPowers)) : null;

        return [
            'splitters' => $result,
            'output_db' => $outputDb,
            'next_db' => $nextDb,
            'client_outputs' => $clientOutputs,
        ];
    }

    /**
     * Power at one named output ("B.3") of an already-computed chain.
     *
     * @param  list<SplitterPower>|null  $splitterPowers
     */
    public static function powerAt(?array $splitterPowers, ?string $output): ?float
    {
        if (! $splitterPowers || ! $output) {
            return null;
        }

        foreach ($splitterPowers as $splitter) {
            foreach ($splitter['outputs'] as $entry) {
                if ($entry['output'] === $output) {
                    return $entry['power'] !== null ? (float) $entry['power'] : null;
                }
            }
        }

        return null;
    }

    /**
     * Free client-facing outputs, in physical port order (port 1 = first).
     *
     * @param  list<SplitterPower>|null  $splitterPowers
     * @return list<string>
     */
    public static function clientOutputs(?array $splitterPowers): array
    {
        $outputs = [];

        foreach ($splitterPowers ?? [] as $splitter) {
            foreach ($splitter['outputs'] as $entry) {
                if ($entry['role'] === 'client') {
                    $outputs[] = $entry['output'];
                }
            }
        }

        return $outputs;
    }

    /**
     * Legacy summary columns, kept so the plain ODC/ODP list pages still
     * show something meaningful: the first balanced ratio and first tap.
     *
     * @param  list<Splitter>  $splitters
     * @return array{splitter_ratio: string|null, splitter_plc: string|null}
     */
    public static function legacySummary(array $splitters): array
    {
        $ratio = null;
        $plc = null;

        foreach ($splitters as $splitter) {
            if ($ratio === null && self::isBalanced($splitter['ratio'])) {
                $ratio = $splitter['ratio'];
            }

            if ($plc === null && self::isTap($splitter['ratio'])) {
                $plc = $splitter['ratio'];
            }
        }

        return ['splitter_ratio' => $ratio, 'splitter_plc' => $plc];
    }

    /**
     * Validate structure: unique keys, known ratios, and each `from` must
     * point at an existing output of an EARLIER splitter, used only once.
     *
     * @param  array<int, mixed>  $splitters
     */
    public static function validationError(array $splitters): ?string
    {
        $outputs = [];
        $used = [];
        $keys = [];

        foreach (array_values($splitters) as $splitter) {
            $key = $splitter['key'] ?? null;
            $ratio = $splitter['ratio'] ?? null;
            $from = $splitter['from'] ?? null;

            if (! is_string($key) || ! preg_match(self::KEY_PATTERN, $key) || isset($keys[$key])) {
                return 'Kode splitter tidak valid atau dobel.';
            }

            if (! is_string($ratio) || ! self::isValidRatio($ratio)) {
                return "Rasio splitter {$key} tidak valid.";
            }

            if ($from !== null) {
                if (! is_string($from) || ! isset($outputs[$from])) {
                    return "Splitter {$key} harus disambung ke output splitter sebelumnya.";
                }

                if (isset($used[$from])) {
                    return "Output {$from} dipakai lebih dari satu splitter.";
                }

                $used[$from] = true;
            }

            $keys[$key] = true;
            foreach (array_keys(self::outputLosses($ratio)) as $index) {
                $outputs[$key.'.'.($index + 1)] = true;
            }
        }

        return null;
    }
}
