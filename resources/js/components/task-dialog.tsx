import { router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import type { FormEvent, KeyboardEvent, Ref, SyntheticEvent } from 'react';
import { useEffect, useId, useImperativeHandle, useRef, useState } from 'react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import { CHOSEN_STATUS_PILL_ID } from '@/components/status-switcher';
import { TaskAssignees } from '@/components/task-assignees';
import { TaskCategories } from '@/components/task-categories';
import {
    TaskDialogLayout,
    TaskProperties,
    TaskTitleField,
} from '@/components/task-dialog-layout';
import { TaskStatusSelect } from '@/components/task-status';
import { TaskDescription } from '@/components/task-description';
import type { TaskDescriptionEditorHandle } from '@/components/task-description';
import {
    isEscapeKeptByCommentEditor,
    TaskComments,
} from '@/components/task-comments';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { useDescriptionDraft } from '@/hooks/use-description-draft';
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

/** Lets the Task dialog check with its contents before it closes. */
type TaskDialogContentHandle = {
    /** Ask what to do with an unsaved Draft, if there is one, and say whether the dialog should stay open for the answer. */
    askBeforeClosing: () => boolean;
};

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
    const content = useRef<TaskDialogContentHandle>(null);

    // A closed Task stays in the page's props until the board has loaded. Showing it again would keep the state of its contents, such as an
    // open editor, for the next time it is opened.
    if (task !== undefined && task !== shownTask && task.id !== closedTaskId) {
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
                if (
                    !open &&
                    !isDeleting &&
                    !content.current?.askBeforeClosing()
                ) {
                    close();
                }
            }}
        >
            {shownTask && (
                <TaskDialogContent
                    key={shownTask.id}
                    ref={content}
                    project={project}
                    members={members}
                    categories={categories}
                    statuses={statuses}
                    task={shownTask}
                    comments={shownComments ?? []}
                    isDeleting={isDeleting}
                    onDeletingChange={setIsDeleting}
                    onClose={close}
                    onClosed={(event) => {
                        // Radix returns focus to a dialog's trigger, but this dialog is opened by a link. The card is looked up because
                        // changing the Status moves it to another column. It is missing if the Task was deleted or the board hides it.
                        event.preventDefault();

                        // Unmount once the dialog has animated closed, so reopening the Task starts afresh.
                        if (!isOpen) {
                            const card = document.getElementById(
                                taskCardLinkId(shownTask.id),
                            );
                            card?.focus();

                            // On a phone the card may be missing, or in a column that is not on screen, which cannot take focus.
                            if (document.activeElement !== card) {
                                document
                                    .getElementById(CHOSEN_STATUS_PILL_ID)
                                    ?.focus();
                            }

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
    onClose,
    onClosed,
    ref,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    task: TaskDetail;
    comments: TaskComment[];
    isDeleting: boolean;
    onDeletingChange: (isDeleting: boolean) => void;
    onClose: () => void;
    onClosed: (event: Event) => void;
    ref: Ref<TaskDialogContentHandle>;
}) {
    const form = useForm({ title: task.title });
    const description = useDescriptionDraft(project, task);
    const descriptionEditor = useRef<TaskDescriptionEditorHandle>(null);
    const [deleteStep, setDeleteStep] = useState<DeleteStep>('idle');
    const [isClosing, setIsClosing] = useState(false);
    const { draft } = description;
    const isAskingAboutDraft = isClosing && description.hasUnsavedChanges;

    // Once the Draft has gone, such as by pressing Cancel, there is nothing left to ask about. The next one must not bring the question back.
    if (isClosing && !description.hasUnsavedChanges) {
        setIsClosing(false);
    }

    useImperativeHandle(ref, () => ({
        askBeforeClosing: () => {
            if (!description.hasUnsavedChanges) {
                return false;
            }

            // The save is about to settle what there is to ask, and closing now would cancel it.
            if (description.isSaving) {
                return true;
            }

            setDeleteStep('idle');
            setIsClosing(true);

            return true;
        },
    }));

    const continueDraft = (): void => {
        setIsClosing(false);
        description.edit();
        // If the editor is not open yet, it takes focus as it opens.
        descriptionEditor.current?.focus();
    };

    // Going back to an open editor, by clicking or typing in it, also answers the footer's question. Focus alone does not, because an image
    // that finishes uploading moves it there.
    const continueDraftInEditor = (event: SyntheticEvent): void => {
        if (
            isAskingAboutDraft &&
            !description.isSaving &&
            event.target instanceof HTMLElement &&
            event.target.isContentEditable
        ) {
            setIsClosing(false);
        }
    };

    const discardAndClose = (): void => {
        description.discard();
        onClose();
    };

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

    // While the footer asks a question, Esc only answers "Keep it" or goes back to the Draft, and nothing being edited sees it. Otherwise,
    // Esc first goes to a Comment editor that is editing a Comment or holds a draft, then to the description while it is being edited, then
    // throws away an unsaved title edit, and only then closes the dialog, which asks about a Draft first.
    const handleEscapeKeyDown = (event: globalThis.KeyboardEvent): void => {
        if (deleteStep === 'confirming') {
            event.preventDefault();
            event.stopPropagation();

            if (!isDeleting) {
                setDeleteStep('dismissed');
            }

            return;
        }

        if (isAskingAboutDraft) {
            event.preventDefault();
            event.stopPropagation();

            if (!description.isSaving) {
                continueDraft();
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
        <TaskDialogLayout
            project={project}
            name={task.identifier}
            hidesFooterWhileTyping={!isAskingAboutDraft}
            onEscapeKeyDown={handleEscapeKeyDown}
            onCloseAutoFocus={onClosed}
            onOpenAutoFocus={(event) => {
                // Focus the dialog itself, so opening it never puts the caret in the title.
                event.preventDefault();
                (event.currentTarget as HTMLElement).focus();
            }}
            footer={
                isAskingAboutDraft ? (
                    <ConfirmClose
                        isSaving={description.isSaving}
                        canSave={!description.isUploading}
                        onDiscard={discardAndClose}
                        onSave={() => {
                            if (draft !== null) {
                                description.save(draft.markdown, {
                                    onSaved: onClose,
                                    onRefused: continueDraft,
                                });
                            }
                        }}
                    />
                ) : deleteStep === 'confirming' ? (
                    <ConfirmDelete
                        isDeleting={isDeleting}
                        onKeep={() => setDeleteStep('dismissed')}
                        onDelete={deleteTask}
                    />
                ) : (
                    <>
                        <p className="text-muted-foreground max-md:flex-1">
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
                )
            }
        >
            <form onSubmit={submitTitle}>
                <TaskTitleField
                    id="task-title"
                    value={form.data.title}
                    onChange={(title) => form.setData('title', title)}
                    onKeyDown={saveTitleOnEnter}
                    onBlur={saveTitle}
                    error={form.errors.title}
                />
            </form>

            <TaskProperties
                idPrefix="task"
                status={
                    <TaskStatusSelect
                        id="task-status"
                        project={project}
                        statuses={statuses}
                        task={task}
                    />
                }
                assignees={
                    <TaskAssignees
                        id="task-assignees"
                        project={project}
                        members={members}
                        task={task}
                    />
                }
                categories={
                    <TaskCategories
                        id="task-categories"
                        project={project}
                        categories={categories}
                        task={task}
                    />
                }
            />

            <div
                className="mb-7"
                onPointerDownCapture={continueDraftInEditor}
                onKeyDownCapture={continueDraftInEditor}
            >
                <TaskDescription
                    project={project}
                    members={members}
                    task={task}
                    description={{ ...description, edit: continueDraft }}
                    editorRef={descriptionEditor}
                />
            </div>

            <TaskComments
                project={project}
                members={members}
                task={task}
                comments={comments}
            />
        </TaskDialogLayout>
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

/**
 * Asks, in place of the footer, what to do with a Draft of the description before the Task closes. Continuing the Draft, in the
 * description above, answers it too. The question itself takes focus, so that screen readers announce it and no key pressed by accident
 * answers it.
 */
function ConfirmClose({
    isSaving,
    canSave,
    onDiscard,
    onSave,
}: {
    isSaving: boolean;
    canSave: boolean;
    onDiscard: () => void;
    onSave: () => void;
}) {
    const question = useRef<HTMLParagraphElement>(null);

    useEffect(() => question.current?.focus(), []);

    return (
        <>
            <p ref={question} tabIndex={-1} className="outline-none">
                Save your changes to the description?
            </p>

            <div className="ml-auto flex gap-1">
                <Button
                    variant="ghost"
                    className="text-[13px] text-danger-text"
                    disabled={isSaving}
                    onClick={onDiscard}
                >
                    Discard
                </Button>

                <Button
                    className="text-[13px]"
                    disabled={isSaving || !canSave}
                    onClick={onSave}
                >
                    Save
                </Button>
            </div>
        </>
    );
}
