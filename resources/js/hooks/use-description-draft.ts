import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import type { ProjectSummary, TaskDetail } from '@/types';

/** A Member's unsaved changes to a Task's description. */
export type Draft = {
    markdown: string;
    /** What the editor writes for the description the Draft was started from, which is how it is known that every change was undone. */
    unchangedMarkdown: string;
    /** The saved description the Draft was started from. */
    startedFrom: string | null;
};

type SaveOptions = {
    onSaved?: () => void;
    /** Called when the server refuses the description, whose reason is then shown with it. */
    onRefused?: () => void;
};

/** A Task's description as it is edited: its Draft, if there is one, and whether it is open in the editor or being saved. */
export type DescriptionDraft = {
    draft: Draft | null;
    isEditing: boolean;
    isSaving: boolean;
    isUploading: boolean;
    /** Whether closing the Task would lose anything: a Draft, or an image that will be part of one once it has uploaded. */
    hasUnsavedChanges: boolean;
    error: string | undefined;
    /** Whether the saved description is no longer the one the Draft was started from. */
    isOutdated: boolean;
    edit: () => void;
    /** Close the editor, keeping the Draft. */
    stopEditing: () => void;
    change: (draft: Draft | null) => void;
    /** Delete the Draft and close the editor. */
    discard: () => void;
    save: (markdown: string, options?: SaveOptions) => void;
    onUploadingChange: (isUploading: boolean) => void;
};

/** How long the offer to undo losing a Draft stays on screen, in milliseconds. */
const UNDO_DURATION = 10_000;

/** A Draft on its way back to its Task, which going back has closed. It is held here because the whole page is rebuilt in between. */
let draftToRestore: { taskId: number; draft: Draft } | null = null;

/**
 * Hold the Draft of a Task's description for as long as the calling component is shown. It is never stored or sent anywhere until it is
 * saved. The browser warns before leaving the page would lose it, and losing it by going back can be undone.
 */
export function useDescriptionDraft(
    project: ProjectSummary,
    task: TaskDetail,
): DescriptionDraft {
    const [draft, setDraft] = useState<Draft | null>(() =>
        draftToRestore?.taskId === task.id ? draftToRestore.draft : null,
    );
    const [isEditing, setIsEditing] = useState(false);
    const [isSaving, setIsSaving] = useState(false);
    const [isUploading, setIsUploading] = useState(false);
    const [error, setError] = useState<string>();

    useEffect(() => {
        draftToRestore = null;
    }, []);

    const hasUnsavedChanges = draft !== null || isUploading;

    useEffect(() => {
        if (!hasUnsavedChanges) {
            return;
        }

        const warnBeforeLeaving = (event: BeforeUnloadEvent): void =>
            event.preventDefault();

        window.addEventListener('beforeunload', warnBeforeLeaving);

        return () =>
            window.removeEventListener('beforeunload', warnBeforeLeaving);
    }, [hasUnsavedChanges]);

    const taskUrl = TaskController.show.url({ project, task });

    useEffect(() => {
        if (draft === null) {
            return;
        }

        // The browser has already gone back by the time it says so, which is too late to ask first.
        const offerUndo = (): void => {
            if (
                window.location.pathname ===
                new URL(taskUrl, window.location.origin).pathname
            ) {
                return;
            }

            toast('Draft discarded', {
                duration: UNDO_DURATION,
                action: {
                    label: 'Undo',
                    onClick: () => {
                        draftToRestore = { taskId: task.id, draft };
                        router.visit(taskUrl, { preserveScroll: true });
                    },
                },
            });
        };

        window.addEventListener('popstate', offerUndo);

        return () => window.removeEventListener('popstate', offerUndo);
    }, [draft, task.id, taskUrl]);

    const discard = (): void => {
        setDraft(null);
        setIsEditing(false);
        setError(undefined);
    };

    const save = (
        markdown: string,
        { onSaved, onRefused }: SaveOptions = {},
    ): void => {
        if (isSaving) {
            return;
        }

        const reportFailedSave = (): false => {
            toast.error(
                'The description could not be saved. Please try again.',
            );

            return false;
        };

        router.patch(
            TaskController.update.url({ project, task }),
            { description: markdown },
            {
                only: ['task'],
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setIsSaving(true);
                    setError(undefined);
                },
                onSuccess: (page) => {
                    const { task: savedTask } = page.props as unknown as {
                        task: TaskDetail;
                    };

                    setIsEditing(false);
                    // Anything typed since the save began is a Draft of what was just saved.
                    setDraft((latest) =>
                        latest === null || latest.markdown === markdown
                            ? null
                            : {
                                  markdown: latest.markdown,
                                  unchangedMarkdown: markdown,
                                  startedFrom: savedTask.description,
                              },
                    );
                    onSaved?.();
                },
                onError: (errors) => {
                    setError(errors.description);
                    onRefused?.();
                },
                onHttpException: reportFailedSave,
                onNetworkError: reportFailedSave,
                onFinish: () => setIsSaving(false),
            },
        );
    };

    return {
        draft,
        isEditing,
        isSaving,
        isUploading,
        hasUnsavedChanges,
        error,
        isOutdated: draft !== null && draft.startedFrom !== task.description,
        edit: () => setIsEditing(true),
        stopEditing: () => setIsEditing(false),
        change: setDraft,
        discard,
        save,
        onUploadingChange: setIsUploading,
    };
}
