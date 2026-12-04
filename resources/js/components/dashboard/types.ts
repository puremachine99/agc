export type WorkOrderType = 'maintenance' | 'psb' | 'jaringan';

export type WorkOrderStatus =
    'pending' | 'in_progress' | 'awaiting_approval' | 'completed' | 'cancelled';

export type FinanceTotals = {
    billed: number;
    billed_count: number;
    collected: number;
    collection_rate: number | null;
    received: number;
    received_count: number;
    operational: number;
    commission: number;
    cost: number;
    net: number;
    margin: number | null;
};

export type FinanceOverview = {
    this_month: FinanceTotals;
    last_month: FinanceTotals;
    position: {
        receivable: number;
        receivable_count: number;
        overdue: number;
        overdue_count: number;
        held_cash: number;
        held_count: number;
        commission_payable: number;
        commission_payable_count: number;
        active_clients: number;
        mrr: number;
        arpu: number;
    };
    trend: { label: string; received: number; cost: number; net: number }[];
    held_by_collectors: {
        name: string;
        amount: number;
        pending: number;
        oldest_paid_at: string | null;
    }[];
};

export type PeopleOverview = {
    clients: {
        active: number;
        pending_installation: number;
        suspended: number;
        inactive: number;
        trashed: number;
        new_this_month: number;
    };
    growth: { label: string; paid: number; pending: number }[];
    team: { sales: number; teknisi: number; collectors: number; users: number };
    top_sales: {
        id: number;
        name: string;
        new_this_month: number;
        active_clients: number;
    }[];
    teknisi_load: {
        id: number;
        name: string;
        open: number;
        completed_this_month: number;
    }[];
};

export type ScheduleEvent = {
    id: number;
    type: WorkOrderType;
    status: WorkOrderStatus;
    scheduled_at: string;
    client: { id: number; name: string; village: string | null } | null;
    teknisi: { id: number; name: string }[];
    note: string | null;
};

export type Schedule = {
    /** "YYYY-MM" */
    month: string;
    events: ScheduleEvent[];
    unscheduled_count: number;
    unscheduled: {
        id: number;
        type: WorkOrderType;
        status: WorkOrderStatus;
        client: { id: number; name: string } | null;
        teknisi: string | null;
    }[];
    /** Empty for a teknisi, who only sees their own jobs. */
    teknisi_options: { id: number; name: string }[];
};

export type AttentionItem = {
    key:
        | 'work_orders_awaiting_approval'
        | 'deposits_pending'
        | 'cancellations_pending'
        | 'clients_pending_installation'
        | 'work_orders_unscheduled';
    label: string;
    count: number;
    amount: number | null;
    tone: 'critical' | 'warning' | 'info';
};

export type NetworkOverview = {
    olts: number;
    odcs: number;
    odps: number;
    ports_used: number;
    ports_capacity: number;
    nearly_full: {
        id: number;
        code: string;
        name: string;
        used: number;
        capacity: number;
    }[];
    nearly_full_count: number;
    power: { good: number; warning: number; bad: number };
};

export const workOrderTypeLabel: Record<WorkOrderType, string> = {
    maintenance: 'Maintenance',
    psb: 'PSB',
    jaringan: 'Jaringan',
};

export const workOrderStatusLabel: Record<WorkOrderStatus, string> = {
    pending: 'Pending',
    in_progress: 'Dikerjakan',
    awaiting_approval: 'Menunggu ACC',
    completed: 'Selesai',
    cancelled: 'Batal',
};
