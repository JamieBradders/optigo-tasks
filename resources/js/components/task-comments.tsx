import { router, usePage } from '@inertiajs/react';
import { isNodeEmpty } from '@tiptap/core';
import type { Editor } from '@tiptap/core';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import { ArrowUp, MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import type { KeyboardEvent, ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import CommentController from '@/actions/App/Http/Controllers/CommentController';
import { BubbleMenu } from '@/components/block-editor';
import { EditorActions, EditorBox } from '@/components/editor-box';
import InputError from '@/components/input-error';
import { RichTextContent } from '@/components/rich-text-content';
import {
    isSuggestionMenuOpen,
    useIsUploadingImages,
} from '@/components/rich-text-editor';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Kbd, KbdGroup } from '@/components/ui/kbd';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { UserAvatar } from '@/components/user-avatar';
import { isUploadingImages, projectImageUploader } from '@/lib/image-uploads';
import type { UploadImage } from '@/lib/image-uploads';
import { richTextExtensions } from '@/lib/rich-text';
import { cn, modifierKeyLabel } from '@/lib/utils';
import type {
    ProjectMember,
    ProjectSummary,
    TaskComment,
    TaskDetail,
} from '@/types';
import '@/components/block-editor/style.css';
import '@/components/extensions/mention/style.css';
import '@/components/rich-text.css';

/** The size of a Comment's author avatar, and of the current user's beside the box for a new one. */
const AVATAR_SIZE = 'size-6.5 text-[10px]';

/**
 * Whether a key press came from inside a Comment editor that should keep Esc to itself, rather than letting it close the Task dialog: one
 * editing a Comment, where Esc cancels the edit, or a new Comment with a draft in it.
 */
export function isEscapeKeptByCommentEditor(event: Event): boolean {
    return (
        event.target instanceof Element &&
        event.target.closest(
            '[data-comment-editor][data-keeps-escape="true"]',
        ) !== null
    );
}

/** Whether a Comment has nothing in it to send: no images, and no text but spaces and line breaks, which the server would refuse. */
function isBlank(editor: Editor): boolean {
    return isNodeEmpty(editor.state.doc, { ignoreWhitespace: true });
}

/**
 * The Task's Comments, oldest first, with the comment box at the bottom. Comments are written in an editor built from the shared extension
 * set, stored as Markdown, and rendered read-only. A Comment only offers the actions the current user may take on it.
 */
export function TaskComments({
    project,
    members,
    task,
    comments,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
    comments: TaskComment[];
}) {
    return (
        <section aria-labelledby="task-comments-heading" className="grid gap-4">
            <h3 id="task-comments-heading" className="text-sm font-semibold">
                Comments
            </h3>

            {comments.length > 0 && (
                <ol className="grid gap-5">
                    {comments.map((comment) => (
                        <CommentItem
                            key={comment.id}
                            project={project}
                            members={members}
                            task={task}
                            comment={comment}
                        />
                    ))}
                </ol>
            )}

            <NewComment project={project} members={members} task={task} />
        </section>
    );
}

function CommentItem({
    project,
    members,
    task,
    comment,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
    comment: TaskComment;
}) {
    const [isEditing, setIsEditing] = useState(false);
    const [isConfirmingDelete, setIsConfirmingDelete] = useState(false);
    const authorName = comment.author?.name ?? 'Deleted user';

    return (
        <li className="group flex gap-2.5">
            <UserAvatar name={authorName} className={AVATAR_SIZE} />

            <div className="grid min-w-0 flex-1 gap-0.5">
                <div className="flex h-5 items-center gap-2 text-sm">
                    <span className="truncate font-semibold">{authorName}</span>

                    <Tooltip>
                        <TooltipTrigger asChild>
                            <time
                                dateTime={comment.created_at}
                                className="shrink-0 text-[13px] text-muted-foreground"
                            >
                                {comment.created_at_diff}
                            </time>
                        </TooltipTrigger>
                        <TooltipContent>
                            {new Date(comment.created_at).toLocaleString(
                                undefined,
                                { dateStyle: 'full', timeStyle: 'short' },
                            )}
                        </TooltipContent>
                    </Tooltip>

                    {comment.is_edited && (
                        <span className="shrink-0 text-[13px] text-muted-foreground">
                            · edited
                        </span>
                    )}

                    {!isEditing &&
                        (comment.can.update || comment.can.delete) && (
                            <CommentMenu
                                comment={comment}
                                onEdit={() => setIsEditing(true)}
                                onDelete={() => setIsConfirmingDelete(true)}
                            />
                        )}
                </div>

                {isEditing ? (
                    <EditComment
                        project={project}
                        members={members}
                        task={task}
                        comment={comment}
                        onDone={() => setIsEditing(false)}
                    />
                ) : (
                    <RichTextContent markdown={comment.body} />
                )}
            </div>

            {comment.can.delete && (
                <DeleteComment
                    project={project}
                    task={task}
                    comment={comment}
                    open={isConfirmingDelete}
                    onOpenChange={setIsConfirmingDelete}
                />
            )}
        </li>
    );
}

function CommentMenu({
    comment,
    onEdit,
    onDelete,
}: {
    comment: TaskComment;
    onEdit: () => void;
    onDelete: () => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Comment options"
                    className="ml-auto size-7 text-muted-foreground opacity-0 transition-opacity group-hover:opacity-100 focus-visible:opacity-100 aria-expanded:opacity-100 [@media(hover:none)]:opacity-100"
                >
                    <MoreHorizontal />
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent align="end" className="min-w-36">
                {comment.can.update && (
                    <DropdownMenuItem onSelect={onEdit}>
                        <Pencil />
                        Edit
                    </DropdownMenuItem>
                )}
                {comment.can.delete && (
                    <DropdownMenuItem variant="destructive" onSelect={onDelete}>
                        <Trash2 />
                        Delete
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

function NewComment({
    project,
    members,
    task,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
}) {
    const { auth } = usePage().props;
    const [isPosting, setIsPosting] = useState(false);
    const [error, setError] = useState<string>();
    const editor = useCommentEditor({
        markdown: '',
        placeholder: 'Leave a comment…',
        uploadImage: projectImageUploader(project),
        members,
        onSubmit: () => post(),
    });

    const post = (): void => {
        if (
            editor === null ||
            isBlank(editor) ||
            isPosting ||
            isUploadingImages(editor)
        ) {
            return;
        }

        const reportFailedPost = (): false => {
            toast.error('The comment could not be posted. Please try again.');

            return false;
        };

        router.post(
            CommentController.store.url({ project, task }),
            { body: editor.getMarkdown() },
            {
                only: ['comments'],
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setIsPosting(true);
                    setError(undefined);
                },
                onSuccess: () => editor.commands.clearContent(),
                onError: (errors) => setError(errors.body),
                onHttpException: reportFailedPost,
                onNetworkError: reportFailedPost,
                onFinish: () => setIsPosting(false),
            },
        );
    };

    return (
        <div className="flex gap-2.5">
            {/* Level with the first line, wherever the box grows to. */}
            <UserAvatar
                name={auth.user.name}
                className={cn(AVATAR_SIZE, 'mt-3.5 md:mt-2')}
            />

            <CommentEditor
                editor={editor}
                error={error}
                className="min-w-0 flex-1"
                boxClassName="flex items-end"
            >
                {({ canSubmit }) => (
                    <SendButton
                        canSend={canSubmit && !isPosting}
                        onSend={post}
                    />
                )}
            </CommentEditor>
        </div>
    );
}

function EditComment({
    project,
    members,
    task,
    comment,
    onDone,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
    comment: TaskComment;
    onDone: () => void;
}) {
    const [isSaving, setIsSaving] = useState(false);
    const [error, setError] = useState<string>();
    const editor = useCommentEditor({
        markdown: comment.body,
        autofocus: true,
        uploadImage: projectImageUploader(project),
        members,
        onSubmit: () => save(),
    });

    const save = (): void => {
        if (
            editor === null ||
            isBlank(editor) ||
            isSaving ||
            isUploadingImages(editor)
        ) {
            return;
        }

        const body = editor.getMarkdown();

        if (body === comment.body) {
            onDone();

            return;
        }

        const reportFailedSave = (): false => {
            toast.error('The comment could not be saved. Please try again.');

            return false;
        };

        router.patch(
            CommentController.update.url({ project, task, comment }),
            { body },
            {
                only: ['comments'],
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setIsSaving(true);
                    setError(undefined);
                },
                onSuccess: onDone,
                onError: (errors) => setError(errors.body),
                onHttpException: reportFailedSave,
                onNetworkError: reportFailedSave,
                onFinish: () => setIsSaving(false),
            },
        );
    };

    return (
        <CommentEditor
            editor={editor}
            error={error}
            onCancel={onDone}
            className="mt-1.5"
        >
            {({ canSubmit }) => (
                <EditorActions
                    canSave={canSubmit}
                    isSaving={isSaving}
                    onSave={save}
                    onCancel={onDone}
                />
            )}
        </CommentEditor>
    );
}

/**
 * The arrow that sends a new Comment. While there is nothing to send it is grey and does nothing, but can still be hovered or focused to
 * learn the shortcut, and keeps focus after sending.
 */
function SendButton({
    canSend,
    onSend,
}: {
    canSend: boolean;
    onSend: () => void;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    size="icon"
                    aria-label="Send comment"
                    aria-keyshortcuts="Meta+Enter Control+Enter"
                    aria-disabled={!canSend}
                    onClick={() => {
                        if (canSend) {
                            onSend();
                        }
                    }}
                    className="m-1.25 size-7.5 shrink-0 aria-disabled:cursor-default aria-disabled:bg-primary-idle"
                >
                    <ArrowUp />
                </Button>
            </TooltipTrigger>
            <TooltipContent className="flex items-center gap-2">
                Send comment
                <KbdGroup>
                    <Kbd>{modifierKeyLabel()}</Kbd>
                    <Kbd>Enter</Kbd>
                </KbdGroup>
            </TooltipContent>
        </Tooltip>
    );
}

/**
 * An editor for a Comment over the given Markdown, built from the shared extension set. Images pasted or dropped into it are uploaded,
 * and typing `@` offers the given Members to mention. ⌘/Ctrl+Enter submits it. Its Markdown is read back with `editor.getMarkdown()`.
 */
function useCommentEditor({
    markdown,
    placeholder,
    autofocus = false,
    uploadImage,
    members,
    onSubmit,
}: {
    markdown: string;
    placeholder?: string;
    autofocus?: boolean;
    uploadImage: UploadImage;
    members: ProjectMember[];
    onSubmit: () => void;
}): Editor | null {
    // The editor is created once, so it reaches the latest submit handler through a ref.
    const submit = useRef(onSubmit);

    useEffect(() => {
        submit.current = onSubmit;
    });

    return useEditor({
        extensions: richTextExtensions({ placeholder, uploadImage, members }),
        content: markdown,
        contentType: 'markdown',
        autofocus: autofocus ? 'end' : false,
        editorProps: {
            handleKeyDown: (_view, event) => {
                if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
                    submit.current();

                    return true;
                }

                return false;
            },
        },
    });
}

/**
 * The comment box: the editor, which is one line until text is added, with a bubble menu for formatting selected text. Its buttons are
 * told whether there is a Comment to submit. Esc cancels an edit, and leaves a draft new Comment by moving focus out of the editor.
 */
function CommentEditor({
    editor,
    error,
    onCancel,
    className,
    boxClassName,
    children,
}: {
    editor: Editor | null;
    error?: string;
    onCancel?: () => void;
    className?: string;
    boxClassName?: string;
    children: (state: { canSubmit: boolean }) => ReactNode;
}) {
    const isEmpty =
        useEditorState({
            editor,
            selector: ({ editor: current }) =>
                current === null || isBlank(current),
        }) ?? true;
    const isUploading = useIsUploadingImages(editor);

    const handleEscape = (event: KeyboardEvent<HTMLDivElement>): void => {
        const isInBubbleMenu =
            event.target instanceof Element &&
            event.target.closest('.block-editor-bubble-menu') !== null;

        // An Esc while the `@` Mention menu is open only closes the menu. This runs before the editor handles the key, while the menu is
        // still open.
        if (
            event.key !== 'Escape' ||
            isInBubbleMenu ||
            isSuggestionMenuOpen(editor)
        ) {
            return;
        }

        if (onCancel !== undefined) {
            onCancel();
        } else if (!isEmpty) {
            editor?.commands.blur();
        }
    };

    return (
        <div
            data-comment-editor
            data-keeps-escape={onCancel !== undefined || !isEmpty}
            onKeyDownCapture={handleEscape}
            className={className}
        >
            <EditorBox className={boxClassName}>
                {editor !== null && <BubbleMenu editor={editor} />}

                <EditorContent
                    editor={editor}
                    data-preset="block"
                    className="block-editor-content editorcn-content min-w-0 flex-1 text-base/normal md:text-sm/normal [&_.ProseMirror]:min-h-0! [&_.ProseMirror]:px-3! [&_.ProseMirror]:py-3.75! md:[&_.ProseMirror]:py-[9.5px]!"
                />

                {children({ canSubmit: !isEmpty && !isUploading })}
            </EditorBox>

            <InputError message={error} className="mt-2" />
        </div>
    );
}

function DeleteComment({
    project,
    task,
    comment,
    open,
    onOpenChange,
}: {
    project: ProjectSummary;
    task: TaskDetail;
    comment: TaskComment;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [isDeleting, setIsDeleting] = useState(false);

    const deleteComment = (): void => {
        const reportFailedDelete = (): false => {
            toast.error('The comment could not be deleted. Please try again.');

            return false;
        };

        router.delete(
            CommentController.destroy.url({ project, task, comment }),
            {
                only: ['comments'],
                preserveScroll: true,
                preserveState: true,
                onStart: () => setIsDeleting(true),
                onSuccess: () => onOpenChange(false),
                onHttpException: reportFailedDelete,
                onNetworkError: reportFailedDelete,
                onFinish: () => setIsDeleting(false),
            },
        );
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogTitle>Delete this comment?</DialogTitle>
                <DialogDescription>
                    The comment will be permanently deleted for every member.
                    This cannot be undone.
                </DialogDescription>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>

                    <Button
                        variant="destructive"
                        onClick={deleteComment}
                        disabled={isDeleting}
                    >
                        Delete comment
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
