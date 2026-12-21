import type { BoardTask, TasksByStatus } from '@/types';

/**
 * Place a Task at the given index in a Status column, taking it out of the column it was in.
 */
export function placeTask(
    tasks: TasksByStatus,
    task: BoardTask,
    status: string,
    index: number,
): TasksByStatus {
    const placed = Object.fromEntries(
        Object.entries(tasks).map(([column, columnTasks]) => [
            column,
            columnTasks.filter((columnTask) => columnTask.id !== task.id),
        ]),
    );

    placed[status] = [
        ...placed[status].slice(0, index),
        task,
        ...placed[status].slice(index),
    ];

    return placed;
}

/**
 * Change some of a Task's card details wherever it sits on the board, such as its title or Assignees.
 */
export function changeTask(
    tasks: TasksByStatus,
    taskId: number,
    changes: Partial<Omit<BoardTask, 'id'>>,
): TasksByStatus {
    return Object.fromEntries(
        Object.entries(tasks).map(([column, columnTasks]) => [
            column,
            columnTasks.map((columnTask) =>
                columnTask.id === taskId
                    ? { ...columnTask, ...changes }
                    : columnTask,
            ),
        ]),
    );
}
