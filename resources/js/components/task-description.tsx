import type { Editor } from '@tiptap/core';
import { CircleAlert, Pencil } from 'lucide-react';
import type { MouseEvent, ReactNode, Ref } from 'react';
import { useEffect, useImperativeHandle, useRef, useState } from 'react';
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
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { DescriptionDraft } from '@/hooks/use-description-draft';
import { isUploadingImages, projectImageUploader } from '@/lib/image-uploads';
import { cn } from '@/lib/utils';
import type { ProjectMember, ProjectSummary, TaskDetail } from '@/types';

/** Lets the Task dialog hand Esc to the description while it is being edited, rather than closing, and return focus to it. */
export type TaskDescriptionEditorHandle = {
    focus: () => void;
    handleEscapeKeyDown: (event: globalThis.KeyboardEvent) => void;
};

/** The size of the description's text, which is the same when reading and editing. An iPhone zooms in on a field with text under 16px. */
const TEXT_SIZE = 'text-base/[1.65] md:text-[15px]/[1.65]';

/**
 * The space around the description while it is read. It hangs into the dialog's margin, so the text lines up with the heading, and its top
 * matches the editor's box, so the text does not move down when editing starts.
 */
const READING_SPACE = '-mx-3.5 -mb-2 rounded-lg px-3.5 py-2.25';

/**
 * The description's place in a Task dialog: below a hairline, with a heading and room for a button across from it. While there are unsaved
 * changes, an icon beside the heading says so, and a tooltip on both explains it.
 */
export function TaskDescriptionSection({
    headingId,
    hasUnsavedChanges = false,
    action,
    children,
}: {
    headingId: string;
    hasUnsavedChanges?: boolean;
    action?: ReactNode;
    children: ReactNode;
}) {
    const heading = (
        <h3 id={headingId} className="text-sm font-semibold">
            Description
        </h3>
    );

    return (
        <section aria-labelledby={headingId} className="mt-5 border-t pt-4">
            <div className="flex min-h-11 items-center justify-between md:min-h-8">
                {hasUnsavedChanges ? (
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <div
                                tabIndex={0}
                                className="flex cursor-default items-center gap-1.5 rounded-sm outline-none focus-visible:ring-1 focus-visible:ring-ring"
                            >
                                {heading}
                                <CircleAlert
                                    role="img"
                                    aria-label="Unsaved changes"
                                    aria-hidden={false}
                                    className="size-4 text-due-soon"
                                />
                            </div>
                        </TooltipTrigger>
                        <TooltipContent>
                            You have unsaved changes
                        </TooltipContent>
                    </Tooltip>
                ) : (
                    heading
                )}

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
 * While there is a Draft, the saved description is still what is read, with an icon that says there are unsaved changes.
 */
export function TaskDescription({
    project,
    members,
    task,
    description,
    editorRef,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
    description: DescriptionDraft;
    editorRef: Ref<TaskDescriptionEditorHandle>;
}) {
    const { draft, isEditing, isSaving, isOutdated, edit } = description;

    // Clicking a link in the description follows it, while clicking anywhere else starts editing.
    const editOnClick = (event: MouseEvent<HTMLDivElement>): void => {
        if (!isSaving && !(event.target as HTMLElement).closest('a')) {
            edit();
        }
    };

    return (
        <TaskDescriptionSection
            headingId="task-description-heading"
            hasUnsavedChanges={!isEditing && draft !== null}
            action={
                !isEditing &&
                task.description !== null && (
                    <Button
                        variant="ghost"
                        className="-mr-2.5 text-muted-foreground"
                        disabled={isSaving}
                        onClick={edit}
                    >
                        <Pencil />
                        {draft === null ? 'Edit' : 'Continue draft'}
                    </Button>
                )
            }
        >
            {!isEditing && isOutdated && <OutdatedDraftWarning />}

            {isEditing ? (
                <TaskDescriptionEditor
                    ref={editorRef}
                    project={project}
                    members={members}
                    task={task}
                    description={description}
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
                    disabled={isSaving}
                    onClick={edit}
                    className={cn(
                        READING_SPACE,
                        TEXT_SIZE,
                        'block w-[calc(100%+1.75rem)] text-left text-muted-foreground transition-[background-color] hover:bg-muted/50',
                    )}
                >
                    {draft === null ? 'Add a description…' : 'Continue draft'}
                </button>
            )}
        </TaskDescriptionSection>
    );
}

/** Warns that saving the Draft would replace a description that its writer has not worked from. */
function OutdatedDraftWarning() {
    return (
        <p className="text-[13px] text-due-soon">
            The description has changed since you started this draft
        </p>
    );
}

function TaskDescriptionEditor({
    project,
    members,
    task,
    description,
    ref,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
    description: DescriptionDraft;
    ref: Ref<TaskDescriptionEditorHandle>;
}) {
    const { draft, isSaving, isOutdated, error } = description;
    // The description may be changed by another Member while this is open.
    const [startedFrom] = useState(
        draft === null ? task.description : draft.startedFrom,
    );
    const unchangedMarkdown = useRef(draft?.unchangedMarkdown);
    const editor = useRichTextEditor({
        markdown: draft?.markdown ?? task.description ?? '',
        placeholder: "Write, or press '/' for commands…",
        uploadImage: projectImageUploader(project),
        members,
        onSubmit: () => save(),
        onLoad: (markdown) => {
            unchangedMarkdown.current ??= markdown;
        },
        onChange: (markdown) => {
            // The editor may tidy the end of the document as it takes focus, just before it has loaded. That is not the Member's change.
            if (unchangedMarkdown.current === undefined) {
                return;
            }

            description.change(
                markdown === unchangedMarkdown.current
                    ? null
                    : {
                          markdown,
                          unchangedMarkdown: unchangedMarkdown.current,
                          startedFrom,
                      },
            );
        },
    });
    const isUploading = useIsUploadingImages(editor);
    const { onUploadingChange } = description;

    // The footer can save the Draft too, and must also wait for its images.
    useEffect(() => {
        onUploadingChange(isUploading);

        return () => onUploadingChange(false);
    }, [isUploading, onUploadingChange]);

    // Esc never closes the dialog while the description is open. It closes the slash command menu, the Mention menu or the link field if
    // one is open, and otherwise goes back to reading, keeping the Draft. It does nothing while the Draft is being saved, or while an image
    // is uploading, which needs the editor to stay open to be put in it.
    useImperativeHandle(ref, () => ({
        focus: () => editor?.commands.focus(),
        handleEscapeKeyDown: (event) => {
            event.preventDefault();

            if (
                !closeEditorMenuOnEscape(editor, event) &&
                !isSaving &&
                !isUploadingImages(editor)
            ) {
                description.stopEditing();
            }
        },
    }));

    const save = (): void => {
        if (editor === null || isSaving || isUploadingImages(editor)) {
            return;
        }

        // Pressing Save closes the menu by itself, but the shortcut does not.
        closeSlashMenu(editor);

        const markdown = editor.getMarkdown();

        // Saving what was only opened would replace anything another Member has written since.
        if (markdown === unchangedMarkdown.current) {
            description.discard();

            return;
        }

        description.save(markdown);
    };

    return (
        <>
            <TaskDescriptionBox editor={editor} error={error}>
                <EditorActions
                    canSave={!isUploading}
                    isSaving={isSaving}
                    onSave={save}
                    onCancel={description.discard}
                />
            </TaskDescriptionBox>

            {isOutdated && (
                <div className="mt-2">
                    <OutdatedDraftWarning />
                </div>
            )}
        </>
    );
}
