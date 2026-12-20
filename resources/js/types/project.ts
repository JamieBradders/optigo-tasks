export type ProjectSummary = {
    id: number;
    name: string;
    key: string;
};

/** A Member of a Project, as the `@` menu offers them for Mentions. */
export type ProjectMember = {
    id: number;
    name: string;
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

/**
 * A Comment on a Task, as the detail dialog lists it. The body is Markdown. The author is null once their account has been deleted.
 * `created_at` is an ISO 8601 time, for showing the exact time. `can` says what the current user may do with the Comment, so the dialog
 * only offers those actions.
 */
export type TaskComment = {
    id: number;
    body: string;
    author: { id: number; name: string } | null;
    created_at: string;
    created_at_diff: string;
    is_edited: boolean;
    can: { update: boolean; delete: boolean };
};
