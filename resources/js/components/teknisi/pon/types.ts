export type PonClient = {
    id: number;
    name: string;
    status: string;
};

export type PonOdpNode = {
    id: number;
    code: string;
    name: string;
    output_db: number | null;
    on_path: boolean;
    clients: PonClient[];
    children: PonOdpNode[];
};

export type PonOdcNode = {
    id: number;
    code: string;
    name: string;
    output_db: number | null;
    on_path: boolean;
    odps: PonOdpNode[];
    children: PonOdcNode[];
};

export type PonDiagram = {
    olt: { id: number; code: string; name: string } | null;
    pon_port: number | null;
    client_id: number;
    odcs: PonOdcNode[];
};

export function formatDb(value: number | null): string {
    return value === null ? '' : `${value.toFixed(2)} dBm`;
}
