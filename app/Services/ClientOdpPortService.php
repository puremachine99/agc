<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Odp;
use App\Models\OdpPort;

class ClientOdpPortService
{
    public function __construct(private readonly PonCascadeService $ponCascade) {}

    /**
     * Attach the client to the given ODP port (or detach it when no ODP/port
     * is given), then recalculate the port's optical power.
     */
    public function sync(Client $client, ?int $odpId, ?int $portNumber, ?float $cableUsedM): void
    {
        $existing = OdpPort::where('client_id', $client->id)->first();

        if (! $odpId || ! $portNumber) {
            $existing?->delete();

            return;
        }

        $odp = Odp::find($odpId);

        if (! $odp) {
            return;
        }

        $port = $existing ?? new OdpPort;

        $port->fill([
            'odp_id' => $odp->id,
            'port_number' => $portNumber,
            'client_id' => $client->id,
        ]);

        if (blank($port->label)) {
            $port->label = $client->name;
        }

        if ($cableUsedM !== null) {
            $port->cable_brought_m = $cableUsedM;
            $port->cable_remaining_m = 0;
        }

        $port->save();

        $this->ponCascade->recalculatePort($port, $odp);
    }
}
