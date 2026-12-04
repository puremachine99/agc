/** A field OPM reading on an ODC, ODP or ODP port (App\Models\PowerMeasurement). */
export type PowerMeasurement = {
    id: number;
    power_dbm: number;
    wavelength_nm: number | null;
    measured_at: string;
    measured_by: { id: number; name: string } | null;
    notes: string | null;
};

/** Response of the "pasang client di port X" simulation endpoint. */
export type ClientSimulation = {
    port_number: number;
    occupied: boolean;
    port_output: string | null;
    base_power_db: number | null;
    cable_loss_db: number | null;
    joint_loss_db: number;
    final_power_db: number | null;
    status: 'good' | 'warning' | 'low' | 'overload' | 'unknown';
};
