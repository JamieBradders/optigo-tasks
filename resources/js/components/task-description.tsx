import { router } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import type { MouseEvent, Ref } from 'react';
import { useImperativeHandle, useState } from 'react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import { EditorActions, EditorBox } from '@/components/editor-box';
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
import { cn } from '@/lib/utils';
import type { ProjectMember, ProjectSummary, TaskDetail } from '@/types';

/** Lets the Task dialog hand Esc to the description while it is being edited, rather than closing. */
export type TaskDescriptionEditorHandle = {
    handleEscapeKeyDown: (event: globalThis.KeyboardEvent) => void;
};

/** The size of the description's text, which is the same when reading and editing. */
const TEXT_SIZE = 'text-[15px]/[1.65]';

/**
 * The space around the description while it is read. It is as wide as the editor's box and its border, so the text does not move when
 * editing starts.
 */
const READING_SPACE = '-mx-3.5 -mb-2 rounded-lg px-3.5 py-2.25';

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
        <section aria-labelledby="task-description-heading">
            <div className="flex min-h-8 items-center justify-between">
                <h3
                    id="task-description-heading"
                    className="text-sm font-semibold"
                >
                    Description
                </h3>

                {!isEditing && task.description !== null && (
                    <Button
                        variant="ghost"
                        className="-mr-2.5 text-muted-foreground"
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
                    className={cn(
                        READING_SPACE,
                        'cursor-text hover:bg-muted/50',
                    )}
                >
                    <RichTextContent
                        markdown={task.description}
                        className={TEXT_SIZE}
                    />
                </div>
            ) : (
                <button
                    type="button"
                    onClick={() => setIsEditing(true)}
                    className={cn(
                        READING_SPACE,
                        TEXT_SIZE,
                        'block w-[calc(100%+1.75rem)] text-left text-muted-foreground transition-[background-color] hover:bg-muted/50',
                    )}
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
        <>
            <EditorBox className="-mx-3.5">
                {/* The editor keeps a gutter on its left for the drag handle and add-block button. It hangs over the box's border and into
                    the dialog's margin, so moving the pointer to them never leaves the editor. In a wide dialog they sit clear of the box. */}
                <RichTextEditor
                    editor={editor}
                    className={cn(
                        TEXT_SIZE,
                        '[&_.block-editor-content]:-ml-6.75 [&_.block-editor-content]:w-auto sm:[&_.block-editor-content]:-ml-10.25 sm:[&_.drag-handle]:-translate-x-4',
                        '[&_.ProseMirror]:min-h-24! [&_.ProseMirror]:py-2! [&_.ProseMirror]:pr-3.25! [&_.ProseMirror]:pl-10! sm:[&_.ProseMirror]:pl-13.5!',
                    )}
                />

                <EditorActions
                    canSave={!isUploading}
                    isSaving={isSaving}
                    onSave={save}
                    onCancel={onDone}
                />
            </EditorBox>

            <InputError message={error} className="mt-2" />
        </>
    );
}
