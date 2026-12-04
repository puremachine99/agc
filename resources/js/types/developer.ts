export type LogException = {
    class: string;
    code: string;
    message: string;
    file: string;
    line: number;
};

export type LogStackFrame = {
    index: number;
    file: string | null;
    line: number | null;
    call: string;
    is_vendor: boolean;
};

export type LogEntry = {
    id: number;
    datetime: string;
    environment: string;
    level: string;
    message: string;
    exception: LogException | null;
    previous: LogException[];
    context_data: Record<string, unknown>;
    stack: LogStackFrame[];
    raw: string;
};
