import { router, useForm } from '@inertiajs/react';
import { CircleCheck, Tag, Trash2, User } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { FormEvent, KeyboardEvent, ReactNode } from 'react';
import { useId, useRef, useState } from 'react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import InputError from '@/components/input-error';
import { TaskAssignees } from '@/components/task-assignees';
import { TaskCategories } from '@/components/task-categories';
import { TaskStatusSelect } from '@/components/task-status';
import { TaskDescription } from '@/components/task-description';
import type { TaskDescriptionEditorHandle } from '@/components/task-description';
import {
    isEscapeKeptByCommentEditor,
    TaskComments,
} from '@/components/task-comments';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { show } from '@/routes/projects';
import { changeTask } from '@/lib/board';
import type {
    Category,
    ProjectMember,
    ProjectSummary,
    StatusOption,
    TaskComment,
    TaskDetail,
    TasksByStatus,
} from '@/types';

/** The id of the link on a Task's card that opens the Task, which takes focus back when the Task's dialog closes. */
export function taskCardLinkId(taskId: number): string {
    return `task-card-link-${taskId}`;
}

/** The footer's steps for deleting a Task: not asked for, waiting for an answer, or dismissed, which returns focus to the button that asked. */
type DeleteStep = 'idle' | 'confirming' | 'dismissed';

/**
 * The open Task, in a wide dialog over its Project's board. Closing the dialog returns to the board's URL.
 */
export function TaskDialog({
    project,
    members,
    categories,
    statuses,
    task,
    comments,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    task: TaskDetail | undefined;
    comments: TaskComment[] | undefined;
}) {
    // The Task and its Comments stay rendered after the page's props have gone, so the dialog can animate closed with them.
    const [shownTask, setShownTask] = useState(task);
    const [shownComments, setShownComments] = useState(comments);
    // The Task the user closed, so the dialog shuts at once instead of waiting for the board's URL to load, and stays shut if a
    // save lands before it does.
    const [closedTaskId, setClosedTaskId] = useState<number>();
    const [isDeleting, setIsDeleting] = useState(false);

    if (task !== undefined && task !== shownTask) {
        setShownTask(task);
    }

    if (comments !== undefined && comments !== shownComments) {
        setShownComments(comments);
    }

    if (task === undefined && closedTaskId !== undefined) {
        setClosedTaskId(undefined);
    }

    const isOpen = task !== undefined && task.id !== closedTaskId;

    const close = (): void => {
        setClosedTaskId(task?.id);

        router.visit(show(project), {
            preserveScroll: true,
            preserveState: true,
        });
    };

    return (
        <Dialog
            open={isOpen}
            onOpenChange={(open) => {
                // The dialog stays open until a delete is answered: Inertia ignores the answer once the board's URL has loaded, which could
                // leave the deleted Task's card on the board.
                if (!open && !isDeleting) {
                    close();
                }
            }}
        >
            {shownTask && (
                <TaskDialogContent
                    key={shownTask.id}
                    project={project}
                    members={members}
                    categories={categories}
                    statuses={statuses}
                    task={shownTask}
                    comments={shownComments ?? []}
                    isDeleting={isDeleting}
                    onDeletingChange={setIsDeleting}
                    onClosed={(event) => {
                        // Radix returns focus to a dialog's trigger, but this dialog is opened by a link. The card is looked up because
                        // changing the Status moves it to another column. It is missing if the Task was deleted or the board hides it.
                        event.preventDefault();

                        // Unmount once the dialog has animated closed, so reopening the Task starts afresh.
                        if (!isOpen) {
                            document
                                .getElementById(taskCardLinkId(shownTask.id))
                                ?.focus();
                            setShownTask(undefined);
                            setShownComments(undefined);
                            setIsDeleting(false);
                        }
                    }}
                />
            )}
        </Dialog>
    );
}

function TaskDialogContent({
    project,
    members,
    categories,
    statuses,
    task,
    comments,
    isDeleting,
    onDeletingChange,
    onClosed,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    task: TaskDetail;
    comments: TaskComment[];
    isDeleting: boolean;
    onDeletingChange: (isDeleting: boolean) => void;
    onClosed: (event: Event) => void;
}) {
    const form = useForm({ title: task.title });
    const descriptionEditor = useRef<TaskDescriptionEditorHandle>(null);
    const [deleteStep, setDeleteStep] = useState<DeleteStep>('idle');

    const deleteTask = (): void => {
        const stopDeleting = (): void => {
            onDeletingChange(false);
            setDeleteStep('dismissed');
        };

        const reportFailedDelete = (): false => {
            stopDeleting();
            toast.error('The task could not be deleted. Please try again.');

            return false;
        };

        onDeletingChange(true);

        // Once the Task is deleted the button stays disabled, because the dialog is still on screen while it animates closed. The delete is
        // async so that another save, such as posting a Comment, does not cancel it.
        router.delete(TaskController.destroy.url({ project, task }), {
            async: true,
            preserveScroll: true,
            preserveState: true,
            onError: reportFailedDelete,
            onHttpException: reportFailedDelete,
            onNetworkError: reportFailedDelete,
            onCancel: stopDeleting,
        });
    };

    // Saves are optimistic, which also makes them async: closing the dialog or changing the Status mid-save never cancels them,
    // and a save that finishes after the dialog has closed does not reopen it.
    const saveTitle = (): void => {
        if (form.processing || !form.isDirty) {
            return;
        }

        const title = form.data.title;

        form.optimistic<{ task: TaskDetail; tasks: TasksByStatus }>(
            (props) => ({
                task: { ...props.task, title },
                tasks: changeTask(props.tasks, task.id, { title }),
            }),
        ).patch(TaskController.update.url({ project, task }), {
            only: ['task', 'tasks'],
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => form.setDefaults(),
        });
    };

    const submitTitle = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        saveTitle();
    };

    // A title is one line, so Enter saves it rather than starting a new line.
    const saveTitleOnEnter = (
        event: KeyboardEvent<HTMLTextAreaElement>,
    ): void => {
        if (event.key === 'Enter') {
            event.preventDefault();
            event.currentTarget.form?.requestSubmit();
        }
    };

    // While the footer asks whether to delete the Task, Esc only answers "Keep it", and nothing being edited sees it. Otherwise,
    // Esc first goes to a Comment editor that is editing a Comment or holds a draft, then to the description while it is being edited, then
    // throws away an unsaved title edit, and only closes the dialog once there is nothing to lose.
    const handleEscapeKeyDown = (event: globalThis.KeyboardEvent): void => {
        if (deleteStep === 'confirming') {
            event.preventDefault();
            event.stopPropagation();

            if (!isDeleting) {
                setDeleteStep('dismissed');
            }

            return;
        }

        if (isEscapeKeptByCommentEditor(event)) {
            event.preventDefault();

            return;
        }

        if (descriptionEditor.current !== null) {
            descriptionEditor.current.handleEscapeKeyDown(event);

            return;
        }

        if (form.isDirty) {
            event.preventDefault();
            form.reset();
            form.clearErrors();
        }
    };

    return (
        <DialogContent
            className="top-18 flex max-h-[calc(100dvh-9rem)] translate-y-0 flex-col gap-0 p-0 outline-none sm:max-w-[min(720px,calc(100%-2.5rem))]"
            aria-describedby={undefined}
            onEscapeKeyDown={handleEscapeKeyDown}
            onCloseAutoFocus={onClosed}
            onOpenAutoFocus={(event) => {
                // Focus the dialog itself, so opening it never puts the caret in the title.
                event.preventDefault();
                (event.currentTarget as HTMLElement).focus();
            }}
        >
            <DialogHeader className="pt-3 pr-14 pl-6">
                <DialogTitle className="flex h-8 min-w-0 items-center gap-1.5 text-[13px] leading-normal font-normal text-muted-foreground">
                    <span className="truncate">{project.name}</span>
                    <span className="text-separator" aria-hidden>
                        /
                    </span>
                    <span className="shrink-0">{task.identifier}</span>
                </DialogTitle>
            </DialogHeader>

            <div className="flex-1 overflow-y-auto px-10 pt-7 pb-9 sm:px-16">
                <form onSubmit={submitTitle} className="grid gap-1">
                    <Label htmlFor="task-title" className="sr-only">
                        Title
                    </Label>

                    <textarea
                        id="task-title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData(
                                'title',
                                event.target.value.replace(/[\r\n]+/g, ' '),
                            )
                        }
                        onKeyDown={saveTitleOnEnter}
                        onBlur={saveTitle}
                        rows={1}
                        maxLength={255}
                        aria-invalid={form.errors.title !== undefined}
                        className="-mx-2.25 -my-1.25 field-sizing-content resize-none rounded-md border border-transparent bg-transparent px-2 py-1 text-[28px] leading-tight font-bold tracking-[-0.025em] break-words transition-[color,box-shadow] outline-none hover:border-input focus-visible:border-ring focus-visible:ring-1 focus-visible:ring-ring aria-invalid:border-destructive"
                    />

                    <InputError message={form.errors.title} />
                </form>

                <dl className="mt-4.5 text-sm">
                    <TaskProperty
                        icon={CircleCheck}
                        label="Status"
                        htmlFor="task-status"
                    >
                        <TaskStatusSelect
                            id="task-status"
                            project={project}
                            statuses={statuses}
                            task={task}
                        />
                    </TaskProperty>

                    <TaskProperty
                        icon={User}
                        label="Assignees"
                        htmlFor="task-assignees"
                    >
                        <TaskAssignees
                            id="task-assignees"
                            project={project}
                            members={members}
                            task={task}
                        />
                    </TaskProperty>

                    <TaskProperty
                        icon={Tag}
                        label="Categories"
                        htmlFor="task-categories"
                    >
                        <TaskCategories
                            id="task-categories"
                            project={project}
                            categories={categories}
                            task={task}
                        />
                    </TaskProperty>
                </dl>

                <div className="mt-5 mb-7 border-t pt-4">
                    <TaskDescription
                        project={project}
                        members={members}
                        task={task}
                        editorRef={descriptionEditor}
                    />
                </div>

                <TaskComments
                    project={project}
                    members={members}
                    task={task}
                    comments={comments}
                />
            </div>

            <DialogFooter className="flex-row flex-wrap items-center justify-between border-t py-2 pr-3.5 pl-6 text-[13px] sm:justify-between">
                {deleteStep === 'confirming' ? (
                    <ConfirmDelete
                        isDeleting={isDeleting}
                        onKeep={() => setDeleteStep('dismissed')}
                        onDelete={deleteTask}
                    />
                ) : (
                    <>
                        <p className="text-muted-foreground">
                            Created by {task.creator?.name ?? 'Deleted user'},{' '}
                            {task.created_at_diff}
                        </p>

                        <Button
                            autoFocus={deleteStep === 'dismissed'}
                            variant="ghost"
                            className="gap-1.5 text-[13px] text-danger-text"
                            onClick={() => setDeleteStep('confirming')}
                        >
                            <Trash2 />
                            Delete task
                        </Button>
                    </>
                )}
            </DialogFooter>
        </DialogContent>
    );
}

/**
 * One of the Task's properties: an icon and a label, then its value.
 */
function TaskProperty({
    icon: Icon,
    label,
    htmlFor,
    children,
}: {
    icon: LucideIcon;
    label: string;
    htmlFor: string;
    children: ReactNode;
}) {
    return (
        <div className="grid min-h-8.5 grid-cols-[132px_minmax(0,1fr)] items-center">
            <dt className="text-muted-foreground">
                <Label
                    htmlFor={htmlFor}
                    className="flex items-center gap-2 font-normal"
                >
                    <Icon className="size-4 shrink-0" aria-hidden />
                    {label}
                </Label>
            </dt>
            <dd className="min-w-0">{children}</dd>
        </div>
    );
}

/**
 * Asks, in place of the footer, whether to delete the Task. Focus starts on "Keep it", which is described by the question so that screen
 * readers announce it.
 */
function ConfirmDelete({
    isDeleting,
    onKeep,
    onDelete,
}: {
    isDeleting: boolean;
    onKeep: () => void;
    onDelete: () => void;
}) {
    const questionId = useId();

    return (
        <>
            <p id={questionId}>Delete this task? You can’t undo this.</p>

            <div className="ml-auto flex gap-1">
                <Button
                    autoFocus
                    variant="ghost"
                    className="text-[13px]"
                    aria-describedby={questionId}
                    disabled={isDeleting}
                    onClick={onKeep}
                >
                    Keep it
                </Button>

                <Button
                    variant="destructive"
                    className="text-[13px]"
                    disabled={isDeleting}
                    onClick={onDelete}
                >
                    Delete task
                </Button>
            </div>
        </>
    );
}
