import {
    Head,
    Link,
    router,
    setLayoutProps,
    useForm,
    useRemember,
} from '@inertiajs/react';
import { Plus, Tag } from 'lucide-react';
import type {
    FocusEvent,
    FormEvent,
    KeyboardEvent,
    MouseEvent,
    ReactNode,
} from 'react';
import { useEffect, useId, useRef, useState } from 'react';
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
import { StatusPill } from '@/components/status-pill';
import { StatusSwitcher } from '@/components/status-switcher';
import { AssigneeAvatars } from '@/components/task-assignees';
import { TaskDialog, taskCardLinkId } from '@/components/task-dialog';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useIsHydrated } from '@/hooks/use-is-hydrated';
import { useIsMobile } from '@/hooks/use-mobile';
import { placeTask } from '@/lib/board';
import { STATUS_CLASSES } from '@/lib/status';
import { cn } from '@/lib/utils';
import { index as categoriesIndex } from '@/routes/projects/categories';
import type {
    BoardTask,
    Category,
    ProjectMember,
    ProjectSummary,
    StatusOption,
    StatusValue,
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
        title: project.name,
        fitsWindow: true,
        headerLinks: [
            {
                title: 'Categories',
                href: categoriesIndex(project),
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

    const [addingToStatus, setAddingToStatus] = useState<StatusValue | null>(
        null,
    );

    // A phone shows one Status at a time. The choice is remembered with the browser's history, because going back from a Task rebuilds
    // the page.
    const isMobile = useIsMobile();
    const isHydrated = useIsHydrated();
    const [rememberedStatus, setShownStatus] = useRemember<StatusValue>(
        FIRST_SHOWN_STATUS,
        'shown-status',
    );
    const shownStatus = isHydrated ? rememberedStatus : FIRST_SHOWN_STATUS;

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

            <Kanban
                value={board}
                onValueChange={showPreview}
                onValueCommit={saveMove}
                onDragCancel={() => setPreview(null)}
                restoreOnCancel
                getItemValue={(task) => String(task.id)}
                className="flex flex-1 flex-col md:min-h-80"
            >
                <StatusSwitcher
                    statuses={statuses}
                    value={shownStatus}
                    onChange={setShownStatus}
                    className="mb-1.5 md:hidden"
                />

                <KanbanBoard className="flex h-full flex-1 gap-3 px-3 pb-3 md:min-h-0 md:overflow-x-auto md:px-8 md:pb-8">
                    {statuses.map((status) => (
                        <StatusColumn
                            key={status.value}
                            project={project}
                            status={status}
                            tasks={board[status.value]}
                            isShown={status.value === shownStatus}
                            isDisabled={
                                isMobile && status.value !== shownStatus
                            }
                            isAdding={addingToStatus === status.value}
                            onStartAdding={() => {
                                setAddingToStatus(status.value);
                                // Keeps the field on screen if the window then narrows to the phone layout.
                                setShownStatus(status.value);
                            }}
                            onStopAdding={() =>
                                // Another column's field may have opened by the time this one closes.
                                setAddingToStatus((current) =>
                                    current === status.value ? null : current,
                                )
                            }
                            headerAction={
                                status.value === DONE_STATUS && (
                                    <ShowAllDoneButton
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

            {/* Sticky rather than fixed, so it takes its own space below the last card instead of covering it. */}
            <div
                data-slot="phone-actions"
                className="sticky bottom-0 z-10 border-t bg-background px-3 pt-2.5 pb-[max(18px,env(safe-area-inset-bottom))] md:hidden"
            >
                <Button
                    className="h-11 w-full rounded-lg text-[15px]"
                    aria-keyshortcuts={CREATE_TASK_SHORTCUT_KEY.toUpperCase()}
                    onClick={openCreateTaskDialog}
                >
                    <Plus />
                    New task
                </Button>
            </div>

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
                initialStatus={isMobile ? shownStatus : undefined}
                open={isCreatingTask}
                onOpenChange={setIsCreatingTask}
            />
        </>
    );
}

/** The Status a phone shows until another is chosen. */
const FIRST_SHOWN_STATUS: StatusValue = 'backlog';

/** The Status whose column hides Tasks completed before the Done window, unless "Show all" is on. */
const DONE_STATUS = 'done';

/**
 * The Done column's "Show all" button. Off, the column shows only recently completed Tasks; the server remembers the choice for the session.
 */
function ShowAllDoneButton({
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

        // The button changes at once, and changes back if the change fails; the Done column follows when the server answers.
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
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className={cn(
                        'px-2 max-md:h-11 max-md:px-3',
                        STATUS_CLASSES.done.text,
                        showAllDone &&
                            'bg-status-done font-medium hover:bg-status-done',
                    )}
                    aria-pressed={showAllDone}
                    onClick={() => changeShowAllDone(!showAllDone)}
                >
                    Show all
                </Button>
            </TooltipTrigger>
            <TooltipContent>
                Include tasks completed more than {doneWindowDays} days ago
            </TooltipContent>
        </Tooltip>
    );
}

function StatusColumn({
    project,
    status,
    tasks,
    isShown,
    isDisabled,
    isAdding,
    onStartAdding,
    onStopAdding,
    headerAction,
}: {
    project: ProjectSummary;
    status: StatusOption;
    tasks: BoardTask[];
    /** Whether this is the one column a phone shows. Wider screens show every column. */
    isShown: boolean;
    /** Whether the column is off screen, where dragging a card with the keyboard must not reach it. */
    isDisabled: boolean;
    isAdding: boolean;
    onStartAdding: () => void;
    onStopAdding: () => void;
    headerAction?: ReactNode;
}) {
    const statusClasses = STATUS_CLASSES[status.value];
    const cardsRef = useRef<HTMLDivElement>(null);

    // The column takes the board's full height, so a card can be dropped below the tinted panel, which is only as tall as its contents. When
    // they would not fit, the cards scroll below the header, except on a phone, where the page scrolls.
    // Statuses are fixed, so a column gets no KanbanColumnHandle and cannot be dragged.
    return (
        <KanbanColumn
            value={status.value}
            disabled={isDisabled}
            aria-label={status.label}
            className={cn(
                'min-w-0 shrink-0 grow basis-56 md:max-w-80',
                !isShown && 'max-md:hidden',
            )}
        >
            <div
                className={cn(
                    'flex flex-col gap-2 rounded-[10px] p-2 md:min-h-0',
                    statusClasses.column,
                    // On a phone an empty column has nothing in it to put on the tint.
                    tasks.length === 0 &&
                        !isAdding &&
                        !headerAction &&
                        'max-md:hidden',
                )}
            >
                {/* On a phone the pill above the board already names the Status, so only an action is left to show. */}
                <header
                    className={cn(
                        'flex min-h-7 shrink-0 items-center gap-2 pl-0.5',
                        !headerAction && 'max-md:sr-only',
                    )}
                >
                    <h2 className="flex max-md:sr-only">
                        <StatusPill status={status} />
                    </h2>
                    <span
                        className={cn(
                            'text-[13px] tabular-nums max-md:sr-only',
                            statusClasses.text,
                        )}
                    >
                        {tasks.length}
                    </span>
                    <div className="ml-auto flex items-center gap-1">
                        {headerAction}

                        <Button
                            variant="ghost"
                            size="icon"
                            className={cn(
                                'size-7 max-md:hidden',
                                statusClasses.text,
                                // Keeps its space while the field is open, so "Show all" stays put.
                                isAdding && 'invisible',
                            )}
                            aria-label={`Add task to ${status.label}`}
                            onClick={onStartAdding}
                        >
                            <Plus />
                        </Button>
                    </div>
                </header>

                {isAdding && (
                    <QuickAddTask
                        project={project}
                        status={status}
                        // A new Task goes to the top, which a scrolled column would not be showing.
                        onAdded={() => cardsRef.current?.scrollTo({ top: 0 })}
                        onClose={onStopAdding}
                    />
                )}

                <KanbanColumnContent
                    ref={cardsRef}
                    value={status.value}
                    // Its padding, taken back by its margin, stops it clipping the cards' shadows and focus rings.
                    className={cn(
                        'empty:hidden md:-mx-2 md:-mt-1 md:-mb-2 md:min-h-0 md:[scrollbar-width:thin] md:overflow-y-auto md:px-2 md:pt-1 md:pb-2',
                        statusClasses.scrollbar,
                    )}
                >
                    {/* The item and its handle share one element, so the card keyboard focus lands on also takes the drag keys. */}
                    {tasks.map((task) => (
                        <KanbanItem
                            key={task.id}
                            value={String(task.id)}
                            disabled={isDisabled}
                            aria-label={taskCardLabel(task)}
                            className="rounded-[7px]"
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
    const titleClasses =
        'text-[15px] leading-[1.4] font-medium break-words md:text-sm md:leading-[1.45]';

    return (
        <div
            data-slot="card"
            // Holding a card on a touch screen picks it up, so it must not also select its text or preview its link.
            className="relative flex flex-col gap-0.75 rounded-[7px] bg-card px-3.5 py-3 text-card-foreground shadow-card [-webkit-touch-callout:none] hover:bg-card-hovered hover:shadow-card-hovered max-md:select-none md:px-3 md:py-2.5"
        >
            <span className="text-xs leading-4.5 text-muted-foreground">
                {task.identifier}
            </span>

            {href ? (
                <Link
                    id={taskCardLinkId(task.id)}
                    href={href}
                    only={['task', 'comments']}
                    preserveScroll
                    preserveState
                    draggable={false}
                    onKeyDown={keepKeyFromStartingDrag}
                    className={cn(
                        titleClasses,
                        'outline-none after:absolute after:inset-0 after:rounded-[7px] focus-visible:after:outline-2 focus-visible:after:outline-offset-1 focus-visible:after:outline-ring',
                    )}
                >
                    {task.title}
                </Link>
            ) : (
                <span className={titleClasses}>{task.title}</span>
            )}

            {(task.categories.length > 0 || task.assignees.length > 0) && (
                <div className="mt-1.5 flex items-end gap-2">
                    {task.categories.length > 0 && (
                        <CategoryChips
                            categories={task.categories}
                            className="min-h-5.5 content-center"
                        />
                    )}

                    {task.assignees.length > 0 && (
                        <AssigneeAvatars
                            assignees={task.assignees}
                            // Avatars are positioned, so they would sit above the title's stretched link and take its clicks.
                            className="pointer-events-none ml-auto shrink-0"
                        />
                    )}
                </div>
            )}
        </div>
    );
}

/**
 * A card at the top of a Status's column for adding Tasks to it by title. It stays open after each one, ready for the next.
 */
function QuickAddTask({
    project,
    status,
    onAdded,
    onClose,
}: {
    project: ProjectSummary;
    status: StatusOption;
    onAdded: () => void;
    onClose: () => void;
}) {
    const form = useForm({ title: '', status: status.value });
    const isTitleEmpty = form.data.title.trim() === '';
    const error = form.errors.title ?? form.errors.status;
    const errorId = useId();
    const titleRef = useRef<HTMLInputElement>(null);
    const isPointerDown = useRef(false);

    useEffect(() => {
        const trackPointer = (event: PointerEvent): void => {
            isPointerDown.current = event.type === 'pointerdown';
        };

        const events = ['pointerdown', 'pointerup', 'pointercancel'] as const;

        events.forEach((type) =>
            window.addEventListener(type, trackPointer, true),
        );

        return () =>
            events.forEach((type) =>
                window.removeEventListener(type, trackPointer, true),
            );
    }, []);

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        titleRef.current?.focus();

        if (form.processing || isTitleEmpty) {
            return;
        }

        form.post(TaskController.store.url(project), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('title');
                onAdded();
            },
        });
    };

    const closeOnEscape = (event: KeyboardEvent<HTMLFormElement>): void => {
        if (event.key === 'Escape') {
            event.preventDefault();
            onClose();
        }
    };

    const closeWhenLeftEmpty = (event: FocusEvent<HTMLFormElement>): void => {
        const isStillInside = event.currentTarget.contains(event.relatedTarget);

        if (isStillInside || form.processing || !isTitleEmpty) {
            return;
        }

        if (!isPointerDown.current) {
            onClose();

            return;
        }

        // Closing moves the Tasks below up, so it waits for the click that left the field to land on what was pressed.
        window.addEventListener('pointerup', () => setTimeout(onClose), {
            once: true,
        });
    };

    // Pressing anywhere else on the card, buttons included, leaves focus in the field.
    const keepFocusInField = (event: MouseEvent<HTMLFormElement>): void => {
        if (event.target !== titleRef.current) {
            event.preventDefault();
        }
    };

    return (
        <form
            onSubmit={submit}
            onKeyDown={closeOnEscape}
            onBlur={closeWhenLeftEmpty}
            onMouseDown={keepFocusInField}
            className="grid shrink-0 gap-2.5 rounded-[7px] bg-card px-3 py-2.5 text-card-foreground shadow-card max-md:[&_[data-slot=button]]:h-11"
        >
            <input
                ref={titleRef}
                value={form.data.title}
                onChange={(event) => form.setData('title', event.target.value)}
                placeholder="Task name"
                aria-label={`New task title in ${status.label}`}
                aria-invalid={error !== undefined}
                aria-describedby={error === undefined ? undefined : errorId}
                maxLength={255}
                autoComplete="off"
                autoFocus
                className="w-full bg-transparent py-0.5 text-base font-medium outline-none placeholder:text-muted-foreground md:text-sm"
            />

            <InputError id={errorId} message={error} />

            <div className="flex gap-1">
                <Button type="submit" size="sm">
                    Add task
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    size="sm"
                    onClick={onClose}
                >
                    Cancel
                </Button>
            </div>
        </form>
    );
}
