<?php

namespace App\Services;

/**
 * Optical budget math for a single ODC/ODP node.
 *
 * A node may have two independent splitters:
 * - "Splitter Ratio" (symmetric PLC, e.g. 1:4): divides power among this
 *   node's own local client ports. Only reduces the local (Output Laser) leg.
 * - "Splitter PLC" (uneven tap, e.g. 20:80): divides the node's input into a
 *   small leg (local, feeds the ratio splitter above) and a large leg
 *   (continues on to the next/child ODP).
 */
class PonCalculator
{
    public static function ratioLossDb(?string $ratio): ?float
    {
        if (! $ratio) {
            return null;
        }

        return config("pon.splitter_ratio_loss_db.{$ratio}");
    }

    /**
     * @param  'small'|'large'  $leg
     */
    public static function tapLossDb(?string $plc, string $leg): ?float
    {
        if (! $plc || ! str_contains($plc, ':')) {
            return null;
        }

        [$a, $b] = array_map('intval', explode(':', $plc, 2));
        $percent = $leg === 'small' ? min($a, $b) : max($a, $b);

        if ($percent <= 0) {
            return null;
        }

        $excess = (float) config('pon.tap_excess_loss_db', 0);

        return round((-10 * log10($percent / 100)) + $excess, 2);
    }

    /**
     * @return array{output_db: float|null, next_db: float|null}
     */
    public static function compute(?float $inputDb, ?string $splitterRatio, ?string $splitterPlc): array
    {
        if ($inputDb === null) {
            return ['output_db' => null, 'next_db' => null];
        }

        $ratioLoss = self::ratioLossDb($splitterRatio) ?? 0.0;
        $tapSmall = self::tapLossDb($splitterPlc, 'small');
        $tapLarge = self::tapLossDb($splitterPlc, 'large');

        $outputDb = round($inputDb - $ratioLoss - ($tapSmall ?? 0.0), 2);
        $nextDb = $tapLarge !== null ? round($inputDb - $tapLarge, 2) : null;

        return ['output_db' => $outputDb, 'next_db' => $nextDb];
    }

    /**
     * Loss (dB) of a number of connectors and fusion splices.
     */
    public static function jointLossDb(int $connectors, int $splices): float
    {
        return round(
            max(0, $connectors) * (float) config('pon.connector_loss_db', 0)
            + max(0, $splices) * (float) config('pon.splice_loss_db', 0),
            2,
        );
    }

    /**
     * Connector + splice loss at the entry of an ODC/ODP. NULL counts fall
     * back to the configured per-box defaults.
     */
    public static function boxJointLossDb(?int $connectorCount, ?int $spliceCount): float
    {
        return self::jointLossDb(
            $connectorCount ?? (int) config('pon.box_connector_count', 0),
            $spliceCount ?? (int) config('pon.box_splice_count', 0),
        );
    }

    /**
     * Connector + splice loss on the drop from an ODP port to the client's ONT.
     */
    public static function clientJointLossDb(): float
    {
        return self::jointLossDb(
            (int) config('pon.client_connector_count', 0),
            (int) config('pon.client_splice_count', 0),
        );
    }

    /**
     * Values the frontend needs to mirror these calculations.
     *
     * @return array{splitterRatioOptions: list<string>, splitterPlcOptions: list<string>, splitterRatioLossDb: array<string, float>, tapExcessLossDb: float, cableLossDbPerKm: float, connectorLossDb: float, spliceLossDb: float, boxConnectorCount: int, boxSpliceCount: int, clientConnectorCount: int, clientSpliceCount: int, powerThresholds: array{goodMinDbm: float, warningMinDbm: float, overloadMaxDbm: float}, measurementToleranceDb: float}
     */
    public static function frontendConfig(): array
    {
        return [
            'splitterRatioOptions' => config('pon.splitter_ratio_options'),
            'splitterPlcOptions' => config('pon.splitter_plc_options'),
            'splitterRatioLossDb' => config('pon.splitter_ratio_loss_db'),
            'tapExcessLossDb' => (float) config('pon.tap_excess_loss_db', 0),
            'cableLossDbPerKm' => (float) config('pon.cable_loss_db_per_km', 0),
            'connectorLossDb' => (float) config('pon.connector_loss_db', 0),
            'spliceLossDb' => (float) config('pon.splice_loss_db', 0),
            'boxConnectorCount' => (int) config('pon.box_connector_count', 0),
            'boxSpliceCount' => (int) config('pon.box_splice_count', 0),
            'clientConnectorCount' => (int) config('pon.client_connector_count', 0),
            'clientSpliceCount' => (int) config('pon.client_splice_count', 0),
            'powerThresholds' => self::powerThresholds(),
            'measurementToleranceDb' => (float) config('pon.measurement_tolerance_db', 2),
        ];
    }

    /**
     * @return array{goodMinDbm: float, warningMinDbm: float, overloadMaxDbm: float}
     */
    public static function powerThresholds(): array
    {
        return [
            'goodMinDbm' => (float) config('pon.power_thresholds.good_min_dbm', -24),
            'warningMinDbm' => (float) config('pon.power_thresholds.warning_min_dbm', -27),
            'overloadMaxDbm' => (float) config('pon.power_thresholds.overload_max_dbm', -8),
        ];
    }

    /**
     * Classify a power level against the configured thresholds. Mirrored by
     * powerStatus() in resources/js/lib/splitterChain.ts.
     *
     * @return 'good'|'warning'|'low'|'overload'|'unknown'
     */
    public static function powerStatus(?float $powerDb, bool $checkOverload = true): string
    {
        if ($powerDb === null) {
            return 'unknown';
        }

        $thresholds = self::powerThresholds();

        return match (true) {
            $checkOverload && $powerDb > $thresholds['overloadMaxDbm'] => 'overload',
            $powerDb >= $thresholds['goodMinDbm'] => 'good',
            $powerDb >= $thresholds['warningMinDbm'] => 'warning',
            default => 'low',
        };
    }

    /**
     * Additional loss from the drop cable run between an ODP and a client's
     * house, based on how much cable was actually used (brought - remaining).
     */
    public static function cableLossDb(?float $usedMeters): ?float
    {
        if ($usedMeters === null || $usedMeters <= 0) {
            return null;
        }

        $perKm = (float) config('pon.cable_loss_db_per_km', 0);

        return round(($usedMeters / 1000) * $perKm, 2);
    }
}
