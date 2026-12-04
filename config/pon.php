<?php

return [
    /*
     * Insertion loss (dB) for symmetric PLC splitters, used for "Splitter Ratio".
     * Edit these to match your vendor's datasheet values.
     */
    'splitter_ratio_loss_db' => [
        '1:2' => 3.4,
        '1:4' => 7.2,
        '1:8' => 10.5,
        '1:16' => 13.5,
        '1:32' => 17.0,
        '1:64' => 20.5,
    ],

    'splitter_ratio_options' => ['1:2', '1:4', '1:8', '1:16', '1:32', '1:64'],

    'splitter_plc_options' => ['5:95', '10:90', '15:85', '20:80', '25:75', '30:70', '35:65', '40:60', '45:55', '50:50'],

    /*
     * Extra excess loss (dB) added on top of the theoretical -10*log10(fraction)
     * split loss when computing tap coupler ("Splitter PLC") legs.
     */
    'tap_excess_loss_db' => 0.5,

    /*
     * Attenuation (dB per kilometer) of the drop cable run from an ODP to a
     * client's house, applied to the length of cable actually used
     * (brought - remaining). Typical single-mode drop cable is ~0.35 dB/km —
     * edit this to match your cable's datasheet.
     */
    'cable_loss_db_per_km' => 0.35,

    /*
     * Loss (dB) of one mated connector pair (adapter/patch, SC/UPC or SC/APC)
     * and of one fusion splice. Typical field values are 0.2–0.5 dB per
     * connector and 0.05–0.1 dB per splice — edit to match your measurements.
     */
    'connector_loss_db' => 0.3,

    'splice_loss_db' => 0.1,

    /*
     * Default number of connectors / splices the signal passes through on
     * its way into each ODC/ODP (e.g. feeder spliced to a pigtail, then
     * patched into the splitter). A box can override these individually.
     */
    'box_connector_count' => 2,

    'box_splice_count' => 1,

    /*
     * Connectors / splices on the drop from an ODP port to the client's ONT
     * (ODP adapter + ONT connector by default).
     */
    'client_connector_count' => 2,

    'client_splice_count' => 0,

    /*
     * Received-power thresholds (dBm) used to colour the topology:
     * - good:     power >= good_min_dbm (and <= overload_max_dbm)
     * - warning:  warning_min_dbm <= power < good_min_dbm
     * - low:      power < warning_min_dbm (too weak for the ONT)
     * - overload: power > overload_max_dbm (too strong, only checked on
     *             ODPs and clients — ODC outputs are naturally strong)
     */
    'power_thresholds' => [
        'good_min_dbm' => -24.0,
        'warning_min_dbm' => -27.0,
        'overload_max_dbm' => -8.0,
    ],

    /*
     * A field OPM reading that differs from the simulated power by more
     * than this many dB is highlighted in the topology detail panel.
     */
    'measurement_tolerance_db' => 2.0,
];
