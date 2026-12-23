import type { StatusValue } from '@/types';

/** Each Status's classes: its pill and the dot inside it, its column's tint, and text placed directly on that tint. */
export const STATUS_CLASSES: Record<
    StatusValue,
    { pill: string; dot: string; column: string; text: string }
> = {
    backlog: {
        pill: 'bg-status-backlog text-status-backlog-foreground',
        dot: 'bg-status-backlog-dot',
        column: 'bg-status-backlog-column',
        text: 'text-status-backlog-foreground',
    },
    todo: {
        pill: 'bg-status-todo text-status-todo-foreground',
        dot: 'bg-status-todo-dot',
        column: 'bg-status-todo-column',
        text: 'text-status-todo-foreground',
    },
    in_progress: {
        pill: 'bg-status-progress text-status-progress-foreground',
        dot: 'bg-status-progress-dot',
        column: 'bg-status-progress-column',
        text: 'text-status-progress-foreground',
    },
    done: {
        pill: 'bg-status-done text-status-done-foreground',
        dot: 'bg-status-done-dot',
        column: 'bg-status-done-column',
        text: 'text-status-done-foreground',
    },
};
