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
    number: number;
    identifier: string;
    title: string;
};

/**
 * A Task as the detail dialog shows it. The description is Markdown, or null when there is none. The Creator is null once their account
 * has been deleted.
 */
export type TaskDetail = BoardTask & {
    description: string | null;
    status: string;
    creator: { id: number; name: string } | null;
    created_at_diff: string;
};

/** A Project's Tasks keyed by Status value, in board order, each Status's Tasks in their saved order. */
export type TasksByStatus = Record<string, BoardTask[]>;
