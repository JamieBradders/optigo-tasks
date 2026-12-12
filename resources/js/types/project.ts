export type ProjectSummary = {
    id: number;
    name: string;
    key: string;
};

export type StatusOption = {
    value: string;
    label: string;
};

export type BoardTask = {
    id: number;
    identifier: string;
    title: string;
};

/** A Project's Tasks keyed by Status value, in board order, each Status's Tasks in their saved order. */
export type TasksByStatus = Record<string, BoardTask[]>;
