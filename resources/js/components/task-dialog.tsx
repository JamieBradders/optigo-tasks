import { router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { FormEvent, KeyboardEvent } from 'react';
import { useRef, useState } from 'react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import InputError from '@/components/input-error';
import { TaskAssignees } from '@/components/task-assignees';
import { TaskCategories } from '@/components/task-categories';
import { TaskDescription } from '@/components/task-description';
import type { TaskDescriptionEditorHandle } from '@/components/task-description';
import {
    isEscapeKeptByCommentEditor,
    TaskComments,
} from '@/components/task-comments';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { show } from '@/routes/projects';
import { changeTask, placeTask } from '@/lib/board';
import type {
    Category,
    ProjectMember,
    ProjectSummary,
    StatusOption,
    TaskComment,
    TaskDetail,
    TasksByStatus,
} from '@/types';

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
                if (!open) {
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
                    onClosed={() => {
                        // Unmount once the dialog has animated closed, so reopening the Task starts afresh.
                        if (!isOpen) {
                            setShownTask(undefined);
                            setShownComments(undefined);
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
    onClosed,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    task: TaskDetail;
    comments: TaskComment[];
    onClosed: () => void;
}) {
    const form = useForm({ title: task.title });
    const descriptionEditor = useRef<TaskDescriptionEditorHandle>(null);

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

    // Esc first goes to a Comment editor that is editing a Comment or holds a draft, then to the description while it is being edited, then
    // throws away an unsaved title edit, and only closes the dialog once there is nothing to lose.
    const handleEscapeKeyDown = (event: globalThis.KeyboardEvent): void => {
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
            className="flex max-h-[calc(100dvh-4rem)] flex-col gap-0 p-0 outline-none sm:max-w-2xl"
            aria-describedby={undefined}
            onEscapeKeyDown={handleEscapeKeyDown}
            onCloseAutoFocus={onClosed}
            onOpenAutoFocus={(event) => {
                // Focus the dialog itself, so opening it never puts the caret in the title.
                event.preventDefault();
                (event.currentTarget as HTMLElement).focus();
            }}
        >
            <DialogHeader className="border-b px-10 py-4 pr-12 text-left">
                <DialogTitle className="font-mono text-sm font-medium text-muted-foreground">
                    {task.identifier}
                </DialogTitle>
            </DialogHeader>

            <div className="flex flex-1 flex-col gap-6 overflow-y-auto px-10 py-5">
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
                        className="-mx-2 field-sizing-content resize-none rounded-md border border-transparent bg-transparent px-2 py-1 text-xl font-semibold break-words transition-[color,box-shadow] outline-none hover:border-input focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20"
                    />

                    <InputError message={form.errors.title} />
                </form>

                <dl className="grid grid-cols-[6rem_1fr] items-center gap-y-3 text-sm">
                    <dt className="text-muted-foreground">
                        <Label htmlFor="task-status" className="font-normal">
                            Status
                        </Label>
                    </dt>
                    <dd>
                        <TaskStatusSelect
                            project={project}
                            statuses={statuses}
                            task={task}
                        />
                    </dd>

                    <dt className="text-muted-foreground">
                        <Label htmlFor="task-assignees" className="font-normal">
                            Assignees
                        </Label>
                    </dt>
                    <dd className="min-w-0">
                        <TaskAssignees
                            id="task-assignees"
                            project={project}
                            members={members}
                            task={task}
                        />
                    </dd>

                    <dt className="text-muted-foreground">
                        <Label
                            htmlFor="task-categories"
                            className="font-normal"
                        >
                            Categories
                        </Label>
                    </dt>
                    <dd className="min-w-0">
                        <TaskCategories
                            id="task-categories"
                            project={project}
                            categories={categories}
                            task={task}
                        />
                    </dd>
                </dl>

                <TaskDescription
                    project={project}
                    members={members}
                    task={task}
                    editorRef={descriptionEditor}
                />

                <p className="text-sm text-muted-foreground">
                    Created by {task.creator?.name ?? 'a deleted user'} ·{' '}
                    {task.created_at_diff}
                </p>

                <TaskComments
                    project={project}
                    members={members}
                    task={task}
                    comments={comments}
                />
            </div>

            <DialogFooter className="flex-row border-t px-10 py-3 sm:justify-start">
                <DeleteTask project={project} task={task} />
            </DialogFooter>
        </DialogContent>
    );
}

function TaskStatusSelect({
    project,
    statuses,
    task,
}: {
    project: ProjectSummary;
    statuses: StatusOption[];
    task: TaskDetail;
}) {
    const changeStatus = (status: string): void => {
        const reportFailedChange = (): false => {
            toast.error('The status could not be changed. Please try again.');

            return false;
        };

        router
            .optimistic<{ task: TaskDetail; tasks: TasksByStatus }>(
                (props) => ({
                    task: { ...props.task, status },
                    tasks: placeTask(
                        props.tasks,
                        {
                            id: task.id,
                            number: task.number,
                            identifier: task.identifier,
                            title: task.title,
                            assignees: task.assignees,
                            categories: task.categories,
                        },
                        status,
                        0,
                    ),
                }),
            )
            .patch(
                TaskController.update.url({ project, task }),
                { status },
                {
                    only: ['task', 'tasks'],
                    preserveScroll: true,
                    preserveState: true,
                    onError: reportFailedChange,
                    onHttpException: reportFailedChange,
                    onNetworkError: reportFailedChange,
                },
            );
    };

    return (
        <Select value={task.status} onValueChange={changeStatus}>
            <SelectTrigger id="task-status" className="w-40">
                <SelectValue />
            </SelectTrigger>

            <SelectContent>
                {statuses.map((status) => (
                    <SelectItem key={status.value} value={status.value}>
                        {status.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function DeleteTask({
    project,
    task,
}: {
    project: ProjectSummary;
    task: TaskDetail;
}) {
    const [isConfirming, setIsConfirming] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const deleteTask = (): void => {
        router.delete(TaskController.destroy.url({ project, task }), {
            preserveScroll: true,
            preserveState: true,
            onStart: () => setIsDeleting(true),
            onSuccess: () => setIsConfirming(false),
            onFinish: () => setIsDeleting(false),
        });
    };

    return (
        <Dialog open={isConfirming} onOpenChange={setIsConfirming}>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="text-destructive hover:text-destructive"
                >
                    <Trash2 />
                    Delete task
                </Button>
            </DialogTrigger>

            <DialogContent>
                <DialogTitle>Delete {task.identifier}?</DialogTitle>
                <DialogDescription>
                    “{task.title}” will be permanently deleted for every member.
                    This cannot be undone.
                </DialogDescription>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>

                    <Button
                        variant="destructive"
                        onClick={deleteTask}
                        disabled={isDeleting}
                    >
                        Delete task
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
