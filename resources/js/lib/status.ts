import type { StatusValue } from '@/types';

/**
 * Each Status's classes: its pill and the dot inside it, its column's tint, and the text and scrollbar placed directly on that tint.
 */
export const STATUS_CLASSES: Record<
    StatusValue,
    {
        pill: string;
        dot: string;
        column: string;
        text: string;
        scrollbar: string;
    }
> = {
    backlog: {
        pill: 'bg-status-backlog text-status-backlog-foreground',
        dot: 'bg-status-backlog-dot',
        column: 'bg-status-backlog-column',
        text: 'text-status-backlog-foreground',
        scrollbar: '[scrollbar-color:var(--status-backlog-dot)_transparent]',
    },
    todo: {
        pill: 'bg-status-todo text-status-todo-foreground',
        dot: 'bg-status-todo-dot',
        column: 'bg-status-todo-column',
        text: 'text-status-todo-foreground',
        scrollbar: '[scrollbar-color:var(--status-todo-dot)_transparent]',
    },
    in_progress: {
        pill: 'bg-status-progress text-status-progress-foreground',
        dot: 'bg-status-progress-dot',
        column: 'bg-status-progress-column',
        text: 'text-status-progress-foreground',
        scrollbar: '[scrollbar-color:var(--status-progress-dot)_transparent]',
    },
    done: {
        pill: 'bg-status-done text-status-done-foreground',
        dot: 'bg-status-done-dot',
        column: 'bg-status-done-column',
        text: 'text-status-done-foreground',
        scrollbar: '[scrollbar-color:var(--status-done-dot)_transparent]',
    },
};
