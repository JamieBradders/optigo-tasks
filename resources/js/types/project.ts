export type ProjectSummary = {
    id: number;
    name: string;
    key: string;
};

/** A Member of a Project, as the `@` menu offers them for Mentions and the Assignee picker for assigning, or as a Task's Assignee. */
export type ProjectMember = {
    id: number;
    name: string;
};

export type StatusOption = {
    value: string;
    label: string;
};

/** A Task as its card shows it. Its Assignees are sorted by name. */
export type BoardTask = {
    id: number;
    number: number;
    identifier: string;
    title: string;
    assignees: ProjectMember[];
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

/** A Member as the Project's settings list them. The Owner is marked. */
export type ProjectMemberListing = {
    id: number;
    name: string;
    email: string;
    is_owner: boolean;
};

/**
 * An Invitation as the Project's settings list it. `expires_at` is an ISO 8601 time, and `expires_on` its date formatted on the server,
 * so server and browser render the same text. `url` is the link to accept it, given only to the Owner, who can copy and share it.
 */
export type PendingInvitation = {
    id: number;
    email: string;
    expires_at: string;
    expires_on: string;
    is_expired: boolean;
    url: string | null;
};
