<?php

namespace App\Services;

use App\Models\Odc;
use App\Models\Odp;
use App\Models\OdpPort;
use App\Models\OltPonPort;

/**
 * Recomputes the optical budget for a node — its input, every splitter
 * output inside it, Output Laser (weakest client port) and Next ODP (signal
 * carried on to the next box) — and cascades the result down through its
 * children, all the way to each client's drop cable.
 */
class PonCascadeService
{
    public function recalculateOdc(Odc $odc): void
    {
        $sourceDb = $odc->parent_odc_id
            ? $this->feedFrom($odc->parentOdc()->first(), $odc->feed_output)
            : ($odc->pon_port
                ? OltPonPort::query()
                    ->where('olt_id', $odc->olt_id)
                    ->where('pon_number', $odc->pon_port)
                    ->where('is_active', true)
                    ->value('output_power_dbm')
                : null);

        $this->applyChain($odc, $this->boxInputDb($odc, $sourceDb));

        $odc->odps()->whereNull('parent_odp_id')->get()->each(
            fn (Odp $odp) => $this->recalculateOdp($odp, $this->feedFrom($odc, $odp->feed_output))
        );

        $odc->childOdcs()->get()->each(
            fn (Odc $child) => $this->recalculateOdc($child)
        );
    }

    /**
     * @param  float|null  $sourceDb  power at the parent's output, before this ODP's feeder cable
     */
    public function recalculateOdp(Odp $odp, ?float $sourceDb): void
    {
        $this->applyChain($odp, $this->boxInputDb($odp, $sourceDb));

        $odp->ports()->get()->each(fn (OdpPort $port) => $this->recalculatePort($port, $odp));

        $odp->childOdps()->get()->each(
            fn (Odp $child) => $this->recalculateOdp($child, $this->feedFrom($odp, $child->feed_output))
        );
    }

    /**
     * Recompute the used-cable length, the cable's added dB loss, and the
     * final power reaching the client's house for a single ODP port. Port N
     * takes the power of the Nth free client output of the ODP's splitter
     * chain (falling back to the ODP's Output Laser).
     */
    public function recalculatePort(OdpPort $port, ?Odp $odp = null): void
    {
        $odp ??= $port->odp;

        $cableUsed = ($port->cable_brought_m !== null
            && $port->cable_remaining_m !== null
            && $port->cable_remaining_m <= $port->cable_brought_m)
            ? round($port->cable_brought_m - $port->cable_remaining_m, 2)
            : null;

        $power = $this->clientPower($odp, $port->port_number, $cableUsed);

        $port->forceFill([
            'cable_used_m' => $cableUsed,
            'cable_loss_db' => $power['cable_loss_db'],
            'final_power_db' => $power['final_power_db'],
        ])->saveQuietly();
    }

    /**
     * Power reaching a client's ONT on port N of an ODP, without saving
     * anything — shared by recalculatePort() and the client simulation.
     *
     * @return array{port_output: string|null, base_power_db: float|null, cable_loss_db: float|null, joint_loss_db: float, final_power_db: float|null}
     */
    public function clientPower(Odp $odp, int $portNumber, ?float $cableUsedM): array
    {
        $cableLoss = PonCalculator::cableLossDb($cableUsedM);
        $jointLoss = PonCalculator::clientJointLossDb();

        $portOutput = SplitterChain::clientOutputs($odp->splitter_powers)[$portNumber - 1] ?? null;
        $basePower = SplitterChain::powerAt($odp->splitter_powers, $portOutput) ?? $odp->output_db;

        return [
            'port_output' => $portOutput,
            'base_power_db' => $basePower,
            'cable_loss_db' => $cableLoss,
            'joint_loss_db' => $jointLoss,
            'final_power_db' => $basePower !== null
                ? round($basePower - ($cableLoss ?? 0.0) - $jointLoss, 2)
                : null,
        ];
    }

    /**
     * Recalculate every ODC (and, transitively, every ODP) attached to an
     * OLT — used whenever a PON port's output power changes.
     */
    public function recalculateOlt(int $oltId): void
    {
        Odc::query()->where('olt_id', $oltId)->whereNull('parent_odc_id')->get()->each(
            fn (Odc $odc) => $this->recalculateOdc($odc)
        );
    }

    /**
     * Recalculate an ODP's own chain by resolving its actual current input
     * from its parent ODP (or its ODC when it's a root ODP under that ODC).
     */
    public function recalculateOdpFromCurrentState(Odp $odp): void
    {
        $feeder = $odp->parent_odp_id ? $odp->parentOdp()->first() : $odp->odc()->first();

        $this->recalculateOdp($odp, $this->feedFrom($feeder, $odp->feed_output));
    }

    private function applyChain(Odc|Odp $node, ?float $inputDb): void
    {
        $chain = SplitterChain::compute($inputDb, $node->effectiveSplitters());

        $node->forceFill([
            'input_db' => $inputDb,
            'output_db' => $chain['output_db'],
            'next_db' => $chain['next_db'],
            'splitter_powers' => $chain['splitters'],
        ])->saveQuietly();
    }

    /**
     * Power a child receives from its feeder node: the specific splitter
     * output it's patched into, when chosen; otherwise the feeder's Next ODP
     * leg (a tap's large leg / a pass-through output), or — for a box whose
     * splitter outputs all go straight down, like an ODC with only a 1:4 —
     * its Output Laser.
     */
    private function feedFrom(Odc|Odp|null $feeder, ?string $feedOutput): ?float
    {
        if (! $feeder) {
            return null;
        }

        $db = SplitterChain::powerAt($feeder->splitter_powers, $feedOutput)
            ?? $feeder->next_db
            ?? $feeder->output_db;

        return $db !== null ? (float) $db : null;
    }

    /**
     * Power reaching a box's first splitter: the source power minus the
     * feeder cable and the connectors/splices at the box entry.
     */
    private function boxInputDb(Odc|Odp $node, mixed $sourceDb): ?float
    {
        if ($sourceDb === null) {
            return null;
        }

        return round(
            (float) $sourceDb
            - (PonCalculator::cableLossDb($node->feeder_cable_m) ?? 0.0)
            - PonCalculator::boxJointLossDb($node->connector_count, $node->splice_count),
            2,
        );
    }
}
