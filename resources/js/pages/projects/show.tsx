import { Head, Link, router, setLayoutProps, useForm } from '@inertiajs/react';
import { Plus, Tag } from 'lucide-react';
import type { FormEvent, KeyboardEvent, ReactNode } from 'react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import DoneColumnController from '@/actions/App/Http/Controllers/DoneColumnController';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import TaskPositionController from '@/actions/App/Http/Controllers/TaskPositionController';
import InputError from '@/components/input-error';
import {
    Kanban,
    KanbanBoard,
    KanbanColumn,
    KanbanColumnContent,
    KanbanItem,
    KanbanItemHandle,
    KanbanOverlay,
} from '@/components/reui/kanban';
import type { KanbanCommitMeta } from '@/components/reui/kanban';
import { CategoryChips } from '@/components/category-chip';
import {
    CREATE_TASK_SHORTCUT_KEY,
    CreateTaskDialog,
    isCreateTaskShortcut,
} from '@/components/create-task-dialog';
import { CATEGORIES_SECTION_ID } from '@/components/project-categories';
import { AssigneeAvatars } from '@/components/task-assignees';
import { TaskDialog } from '@/components/task-dialog';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { placeTask } from '@/lib/board';
import { edit, show } from '@/routes/projects';
import type {
    BoardTask,
    Category,
    ProjectMember,
    ProjectSummary,
    StatusOption,
    TaskComment,
    TaskDetail,
    TasksByStatus,
} from '@/types';

export default function ShowProject({
    project,
    statuses,
    tasks,
    showAllDone,
    doneWindowDays,
    members,
    categories,
    task,
    comments,
}: {
    project: ProjectSummary;
    statuses: StatusOption[];
    tasks: TasksByStatus;
    showAllDone: boolean;
    doneWindowDays: number;
    members: ProjectMember[];
    categories: Category[];
    task?: TaskDetail;
    comments?: TaskComment[];
}) {
    const [isCreatingTask, setIsCreatingTask] = useState(false);
    // Layout props are compared by value on every render, so the header's button needs the same function each time; a new one would
    // re-render the layout, and with it this page, without end. It is held in state because the React Compiler drops useCallback and
    // does not memoize a value handed to setLayoutProps, while state keeps one function for the page's lifetime.
    const [openCreateTaskDialog] = useState(
        () => (): void => setIsCreatingTask(true),
    );

    setLayoutProps({
        breadcrumbs: [
            {
                title: project.name,
                href: show(project),
            },
        ],
        headerLinks: [
            {
                title: 'Categories',
                href: `${edit.url(project)}#${CATEGORIES_SECTION_ID}`,
                icon: Tag,
            },
        ],
        headerActions: [
            {
                title: 'New task',
                icon: Plus,
                shortcut: CREATE_TASK_SHORTCUT_KEY.toUpperCase(),
                onClick: openCreateTaskDialog,
            },
        ],
    });

    const [addingToStatus, setAddingToStatus] = useState<string | null>(null);

    useEffect(() => {
        const openCreateTaskOnShortcut = (
            event: globalThis.KeyboardEvent,
        ): void => {
            if (isCreateTaskShortcut(event)) {
                // Stops the C being typed into the dialog's title as it takes focus.
                event.preventDefault();
                setIsCreatingTask(true);
            }
        };

        window.addEventListener('keydown', openCreateTaskOnShortcut);

        return () =>
            window.removeEventListener('keydown', openCreateTaskOnShortcut);
    }, []);

    // The board as dragged, shown until the page's tasks prop next changes. Inertia applies an optimistic update a tick after
    // the request starts, so holding the dropped board until then stops the card bouncing back to where it came from.
    const [preview, setPreview] = useState<{
        tasks: TasksByStatus;
        basedOn: TasksByStatus;
    } | null>(null);
    const board = preview?.basedOn === tasks ? preview.tasks : tasks;

    const showPreview = (previewTasks: TasksByStatus): void =>
        setPreview({ tasks: previewTasks, basedOn: tasks });

    const saveMove = (
        movedTasks: TasksByStatus,
        { overContainer, overIndex }: KanbanCommitMeta<BoardTask>,
    ): void => {
        showPreview(movedTasks);

        const task = movedTasks[overContainer][overIndex];
        // The server places the Task against the card now directly above it, not by index, because the board may hide some of the
        // column's Tasks.
        const taskAbove = movedTasks[overContainer][overIndex - 1];

        const reportFailedMove = (): false => {
            toast.error('The task could not be moved. Please try again.');

            return false;
        };

        // The optimistic update keeps the drop on screen while it saves, and Inertia rolls it back if the save fails. It applies only this
        // move, so rolling back an earlier failed save never resurrects it. Saves run async, so a second drop does not cancel
        // one still in flight.
        router
            .optimistic<{ tasks: TasksByStatus }>((props) => ({
                tasks: placeTask(props.tasks, task, overContainer, overIndex),
            }))
            .patch(
                TaskPositionController.update.url({ project, task }),
                {
                    status: overContainer,
                    after_task_id: taskAbove?.id ?? null,
                },
                {
                    only: ['tasks'],
                    async: true,
                    preserveScroll: true,
                    preserveState: true,
                    onError: reportFailedMove,
                    onHttpException: reportFailedMove,
                    onNetworkError: reportFailedMove,
                },
            );
    };

    useEffect(() => {
        const reloadTasks = (): void =>
            router.reload({ only: ['tasks', 'showAllDone'] });

        window.addEventListener('focus', reloadTasks);

        return () => window.removeEventListener('focus', reloadTasks);
    }, []);

    return (
        <>
            <Head title={project.name} />

            <h1 className="sr-only">{project.name} board</h1>

            <Kanban
                value={board}
                onValueChange={showPreview}
                onValueCommit={saveMove}
                onDragCancel={() => setPreview(null)}
                restoreOnCancel
                getItemValue={(task) => String(task.id)}
                className="flex flex-1 flex-col"
            >
                <KanbanBoard className="flex h-full flex-1 gap-4 overflow-x-auto p-4">
                    {statuses.map((status) => (
                        <StatusColumn
                            key={status.value}
                            project={project}
                            status={status}
                            tasks={board[status.value]}
                            isAdding={addingToStatus === status.value}
                            onStartAdding={() =>
                                setAddingToStatus(status.value)
                            }
                            onStopAdding={() => setAddingToStatus(null)}
                            headerAction={
                                status.value === DONE_STATUS && (
                                    <ShowAllDoneSwitch
                                        project={project}
                                        showAllDone={showAllDone}
                                        doneWindowDays={doneWindowDays}
                                    />
                                )
                            }
                        />
                    ))}
                </KanbanBoard>

                <KanbanOverlay>
                    {({ value }) => {
                        const task = Object.values(board)
                            .flat()
                            .find((task) => String(task.id) === value);

                        return task ? <TaskCard task={task} /> : null;
                    }}
                </KanbanOverlay>
            </Kanban>

            <TaskDialog
                project={project}
                members={members}
                categories={categories}
                statuses={statuses}
                task={task}
                comments={comments}
            />

            <CreateTaskDialog
                project={project}
                members={members}
                categories={categories}
                statuses={statuses}
                open={isCreatingTask}
                onOpenChange={setIsCreatingTask}
            />
        </>
    );
}

/** The Status whose column hides Tasks completed before the Done window, unless "Show all" is on. */
const DONE_STATUS = 'done';

/**
 * The Done column's "Show all" switch. Off, the column shows only recently completed Tasks; the server remembers the choice for the session.
 */
function ShowAllDoneSwitch({
    project,
    showAllDone,
    doneWindowDays,
}: {
    project: ProjectSummary;
    showAllDone: boolean;
    doneWindowDays: number;
}) {
    const changeShowAllDone = (showAll: boolean): void => {
        const reportFailedChange = (): false => {
            toast.error(
                'The done column could not be changed. Please try again.',
            );

            return false;
        };

        // The switch flips at once, and flips back if the change fails; the Done column follows when the server answers.
        router
            .optimistic<{ showAllDone: boolean }>(() => ({
                showAllDone: showAll,
            }))
            .put(
                DoneColumnController.update.url(project),
                { show_all: showAll },
                {
                    only: ['tasks', 'showAllDone'],
                    preserveScroll: true,
                    preserveState: true,
                    onError: reportFailedChange,
                    onHttpException: reportFailedChange,
                    onNetworkError: reportFailedChange,
                },
            );
    };

    return (
        <div
            className="flex items-center gap-1.5 pr-1"
            title={`Include tasks completed more than ${doneWindowDays} days ago`}
        >
            <Switch
                id="show-all-done"
                size="sm"
                checked={showAllDone}
                onCheckedChange={changeShowAllDone}
            />
            <Label
                htmlFor="show-all-done"
                className="text-xs font-normal text-muted-foreground"
            >
                Show all
            </Label>
        </div>
    );
}

function StatusColumn({
    project,
    status,
    tasks,
    isAdding,
    onStartAdding,
    onStopAdding,
    headerAction,
}: {
    project: ProjectSummary;
    status: StatusOption;
    tasks: BoardTask[];
    isAdding: boolean;
    onStartAdding: () => void;
    onStopAdding: () => void;
    headerAction?: ReactNode;
}) {
    // Statuses are fixed, so a column gets no KanbanColumnHandle and cannot be dragged.
    return (
        <KanbanColumn
            value={status.value}
            aria-label={status.label}
            className="w-72 shrink-0 rounded-xl bg-muted/50"
        >
            <header className="flex items-center gap-2 py-1.5 pr-1.5 pl-3">
                <h2 className="text-sm font-medium">{status.label}</h2>
                <span className="text-xs text-muted-foreground tabular-nums">
                    {tasks.length}
                </span>
                <div className="ml-auto flex items-center gap-1">
                    {headerAction}

                    <Button
                        variant="ghost"
                        size="icon"
                        className="size-7"
                        aria-label={`Add task to ${status.label}`}
                        onClick={onStartAdding}
                    >
                        <Plus />
                    </Button>
                </div>
            </header>

            <div className="flex flex-1 flex-col gap-2 px-2 pb-2">
                {isAdding && (
                    <QuickAddTask
                        project={project}
                        status={status}
                        onClose={onStopAdding}
                    />
                )}

                <KanbanColumnContent value={status.value} className="flex-1">
                    {/* The item and its handle share one element, so the card keyboard focus lands on also takes the drag keys. */}
                    {tasks.map((task) => (
                        <KanbanItem
                            key={task.id}
                            value={String(task.id)}
                            aria-label={taskCardLabel(task)}
                            className="rounded-lg outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                            asChild
                        >
                            <KanbanItemHandle>
                                <TaskCard
                                    task={task}
                                    href={TaskController.show.url({
                                        project,
                                        task,
                                    })}
                                />
                            </KanbanItemHandle>
                        </KanbanItem>
                    ))}

                    {tasks.length === 0 && !isAdding && (
                        <p className="rounded-lg border border-dashed px-3 py-6 text-center text-xs text-muted-foreground">
                            No tasks
                        </p>
                    )}
                </KanbanColumnContent>
            </div>
        </KanbanColumn>
    );
}

/**
 * Name a card for screen readers by its Task Identifier, title, Categories and Assignees, since its label replaces what the card shows.
 */
function taskCardLabel(task: BoardTask): string {
    let label = `${task.identifier}: ${task.title}`;

    if (task.categories.length > 0) {
        label += `, categories ${task.categories.map((category) => category.name).join(', ')}`;
    }

    if (task.assignees.length > 0) {
        label += `, assigned to ${task.assignees.map((assignee) => assignee.name).join(', ')}`;
    }

    return label;
}

/**
 * Stop Enter and Space on a card's link from reaching the card, where they would pick the card up for a keyboard drag instead of opening it.
 */
function keepKeyFromStartingDrag(
    event: KeyboardEvent<HTMLAnchorElement>,
): void {
    if (event.key === 'Enter' || event.key === ' ') {
        event.stopPropagation();
    }
}

/**
 * A Task's card. Given an href, its title links to the Task's dialog and stretches over the whole card, so clicking anywhere on the card
 * opens it, while dragging the card still moves it.
 */
function TaskCard({ task, href }: { task: BoardTask; href?: string }) {
    return (
        <Card className="relative gap-1 rounded-lg px-3 py-2.5 shadow-xs">
            <span className="text-xs text-muted-foreground tabular-nums">
                {task.identifier}
            </span>

            {href ? (
                <Link
                    href={href}
                    only={['task', 'comments']}
                    preserveScroll
                    preserveState
                    draggable={false}
                    onKeyDown={keepKeyFromStartingDrag}
                    className="text-sm break-words outline-none after:absolute after:inset-0 after:rounded-lg focus-visible:after:ring-[3px] focus-visible:after:ring-ring/50"
                >
                    {task.title}
                </Link>
            ) : (
                <span className="text-sm break-words">{task.title}</span>
            )}

            {task.categories.length > 0 && (
                <CategoryChips categories={task.categories} className="mt-1" />
            )}

            {task.assignees.length > 0 && (
                <AssigneeAvatars
                    assignees={task.assignees}
                    className="justify-end"
                />
            )}
        </Card>
    );
}

function QuickAddTask({
    project,
    status,
    onClose,
}: {
    project: ProjectSummary;
    status: StatusOption;
    onClose: () => void;
}) {
    const form = useForm({ title: '', status: status.value });
    const isTitleEmpty = form.data.title.trim() === '';

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.processing || isTitleEmpty) {
            return;
        }

        form.post(TaskController.store.url(project), {
            preserveScroll: true,
            onSuccess: () => form.reset('title'),
        });
    };

    const closeOnEscape = (event: KeyboardEvent<HTMLInputElement>): void => {
        if (event.key === 'Escape') {
            event.preventDefault();
            onClose();
        }
    };

    const closeWhenEmpty = (): void => {
        if (!form.processing && isTitleEmpty) {
            onClose();
        }
    };

    return (
        <form onSubmit={submit} className="grid gap-1">
            <Input
                value={form.data.title}
                onChange={(event) => form.setData('title', event.target.value)}
                onKeyDown={closeOnEscape}
                onBlur={closeWhenEmpty}
                placeholder="Task title"
                aria-label={`New task title in ${status.label}`}
                aria-invalid={form.errors.title !== undefined}
                maxLength={255}
                autoComplete="off"
                autoFocus
                className="bg-background"
            />

            <InputError message={form.errors.title ?? form.errors.status} />
        </form>
    );
}
