import { router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import type { MouseEvent, Ref } from 'react';
import { useImperativeHandle, useState } from 'react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import InputError from '@/components/input-error';
import { RichTextContent } from '@/components/rich-text-content';
import {
    closeEditorMenuOnEscape,
    RichTextEditor,
    useIsUploadingImages,
    useRichTextEditor,
} from '@/components/rich-text-editor';
import { Button } from '@/components/ui/button';
import { isUploadingImages, projectImageUploader } from '@/lib/image-uploads';
import type { ProjectMember, ProjectSummary, TaskDetail } from '@/types';

/** Lets the Task dialog hand Esc to the description while it is being edited, rather than closing. */
export type TaskDescriptionEditorHandle = {
    handleEscapeKeyDown: (event: globalThis.KeyboardEvent) => void;
};

/**
 * The Task's description: rendered read-only until a Member chooses to edit it, then in the block editor. It loads and saves Markdown.
 */
export function TaskDescription({
    project,
    members,
    task,
    editorRef,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
    editorRef: Ref<TaskDescriptionEditorHandle>;
}) {
    const [isEditing, setIsEditing] = useState(false);

    // Clicking a link in the description follows it, while clicking anywhere else starts editing.
    const editOnClick = (event: MouseEvent<HTMLDivElement>): void => {
        if (!(event.target as HTMLElement).closest('a')) {
            setIsEditing(true);
        }
    };

    return (
        <section
            aria-labelledby="task-description-heading"
            className="grid gap-2"
        >
            <div className="flex min-h-8 items-center justify-between">
                <h3
                    id="task-description-heading"
                    className="text-sm font-medium"
                >
                    Description
                </h3>

                {!isEditing && task.description !== null && (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setIsEditing(true)}
                    >
                        <Pencil />
                        Edit
                    </Button>
                )}
            </div>

            {isEditing ? (
                <TaskDescriptionEditor
                    ref={editorRef}
                    project={project}
                    members={members}
                    task={task}
                    onDone={() => setIsEditing(false)}
                />
            ) : task.description !== null ? (
                <div
                    onClick={editOnClick}
                    className="-mx-2 cursor-text rounded-md px-2 py-2 hover:bg-muted/50"
                >
                    <RichTextContent markdown={task.description} />
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => setIsEditing(true)}
                    className="-mx-2 rounded-md px-2 py-2 text-left text-sm text-muted-foreground transition-colors outline-none hover:bg-muted/50 focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    Add a description…
                </button>
            )}
        </section>
    );
}

function TaskDescriptionEditor({
    project,
    members,
    task,
    onDone,
    ref,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
    onDone: () => void;
    ref: Ref<TaskDescriptionEditorHandle>;
}) {
    const editor = useRichTextEditor({
        markdown: task.description ?? '',
        placeholder: "Write, or press '/' for commands…",
        uploadImage: projectImageUploader(project),
        members,
    });
    const isUploading = useIsUploadingImages(editor);
    const [isSaving, setIsSaving] = useState(false);
    const [error, setError] = useState<string>();

    // Esc never closes the dialog while the description is open. It closes the slash command menu, the Mention menu or the link field if
    // one is open, and otherwise throws the edit away.
    useImperativeHandle(ref, () => ({
        handleEscapeKeyDown: (event) => {
            event.preventDefault();

            if (!closeEditorMenuOnEscape(editor, event)) {
                onDone();
            }
        },
    }));

    const save = (): void => {
        if (editor === null || isSaving || isUploadingImages(editor)) {
            return;
        }

        const description = editor.getMarkdown();

        if (description === (task.description ?? '')) {
            onDone();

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
            { description },
            {
                only: ['task'],
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setIsSaving(true);
                    setError(undefined);
                },
                onSuccess: onDone,
                onError: (errors) => setError(errors.description),
                onHttpException: reportFailedSave,
                onNetworkError: reportFailedSave,
                onFinish: () => setIsSaving(false),
            },
        );
    };

    return (
        <div className="grid gap-2">
            {/* The editor keeps a gutter on its left for the drag handle and add-block button. It hangs in the dialog's margin, so the text
                lines up with the read-only description. */}
            <div className="-ml-8">
                <RichTextEditor editor={editor} />
            </div>

            <InputError message={error} />

            <div className="flex gap-2">
                <Button
                    size="sm"
                    onClick={save}
                    disabled={isSaving || isUploading}
                >
                    Save
                </Button>
                <Button
                    size="sm"
                    variant="ghost"
                    onClick={onDone}
                    disabled={isSaving}
                >
                    Cancel
                </Button>
            </div>
        </div>
    );
}
