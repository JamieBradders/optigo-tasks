import { router } from '@inertiajs/react';
import type { Editor } from '@tiptap/core';
import { Pencil } from 'lucide-react';
import type { MouseEvent, ReactNode, Ref } from 'react';
import { useImperativeHandle, useState } from 'react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import { EditorActions, EditorBox } from '@/components/editor-box';
import InputError from '@/components/input-error';
import { RichTextContent } from '@/components/rich-text-content';
import {
    closeEditorMenuOnEscape,
    closeSlashMenu,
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

/** The size of the description's text, which is the same when reading and editing. An iPhone zooms in on a field with text under 16px. */
const TEXT_SIZE = 'text-base/[1.65] md:text-[15px]/[1.65]';

/**
 * The space around the description while it is read. It hangs into the dialog's margin, so the text lines up with the heading, and its top
 * matches the editor's box, so the text does not move down when editing starts.
 */
const READING_SPACE = '-mx-3.5 -mb-2 rounded-lg px-3.5 py-2.25';

/** The description's place in a Task dialog: below a hairline, with a heading and room for a button across from it. */
export function TaskDescriptionSection({
    headingId,
    action,
    children,
}: {
    headingId: string;
    action?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section aria-labelledby={headingId} className="mt-5 border-t pt-4">
            <div className="flex min-h-11 items-center justify-between md:min-h-8">
                <h3 id={headingId} className="text-sm font-semibold">
                    Description
                </h3>

                {action}
            </div>

            {children}
        </section>
    );
}

/** The box a description is written in, with any buttons for it inside at the bottom, and any error below. */
export function TaskDescriptionBox({
    editor,
    error,
    children,
}: {
    editor: Editor | null;
    error: string | undefined;
    children?: ReactNode;
}) {
    return (
        <>
            <EditorBox>
                {/* The editor keeps a gutter on its left for the drag handle and add-block button. It hangs over the box's border and into
                    the dialog's margin, so moving the pointer to them never leaves the editor. In a wide dialog they sit clear of the box. */}
                <RichTextEditor
                    editor={editor}
                    className={cn(
                        TEXT_SIZE,
                        '[&_.block-editor-content]:-ml-6 [&_.block-editor-content]:w-auto md:[&_.block-editor-content]:-ml-10.25 md:[&_.drag-handle]:-translate-x-4',
                        '[&_.block-editor-bottom-bar]:rounded-b-[7px]',
                        '[&_.ProseMirror]:min-h-24! [&_.ProseMirror]:py-2! [&_.ProseMirror]:pr-3.25! [&_.ProseMirror]:pl-9.25! md:[&_.ProseMirror]:pl-13.5!',
                    )}
                />

                {children}
            </EditorBox>

            <InputError message={error} className="mt-2" />
        </>
    );
}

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
        <TaskDescriptionSection
            headingId="task-description-heading"
            action={
                !isEditing &&
                task.description !== null && (
                    <Button
                        variant="ghost"
                        className="-mr-2.5 text-muted-foreground"
                        onClick={() => setIsEditing(true)}
                    >
                        <Pencil />
                        Edit
                    </Button>
                )
            }
        >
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
        </TaskDescriptionSection>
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
        onSubmit: () => save(),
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

        // Pressing Save closes the menu by itself, but the shortcut does not.
        closeSlashMenu(editor);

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
        <TaskDescriptionBox editor={editor} error={error}>
            <EditorActions
                canSave={!isUploading}
                isSaving={isSaving}
                onSave={save}
                onCancel={onDone}
            />
        </TaskDescriptionBox>
    );
}
