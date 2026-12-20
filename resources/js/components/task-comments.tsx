import { router, usePage } from '@inertiajs/react';
import type { Editor } from '@tiptap/core';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import { MoreHorizontal, Pencil, Trash2 } from 'lucide-react';
import type { KeyboardEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import CommentController from '@/actions/App/Http/Controllers/CommentController';
import { BubbleMenu } from '@/components/block-editor';
import InputError from '@/components/input-error';
import { RichTextContent } from '@/components/rich-text-content';
import { isSuggestionMenuOpen } from '@/components/rich-text-editor';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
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
import { useInitials } from '@/hooks/use-initials';
import { projectImageUploader } from '@/lib/image-uploads';
import type { UploadImage } from '@/lib/image-uploads';
import { richTextExtensions } from '@/lib/rich-text';
import type {
    ProjectMember,
    ProjectSummary,
    TaskComment,
    TaskDetail,
} from '@/types';
import '@/components/block-editor/style.css';
import '@/components/extensions/mention/style.css';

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
        <section
            aria-labelledby="task-comments-heading"
            className="grid gap-4 border-t pt-5"
        >
            <h3 id="task-comments-heading" className="text-sm font-medium">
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
        <li className="group flex gap-3">
            <UserAvatar name={authorName} />

            <div className="grid min-w-0 flex-1 gap-1">
                <div className="flex min-h-7 items-center gap-2 text-sm">
                    <span className="truncate font-medium">{authorName}</span>

                    <Tooltip>
                        <TooltipTrigger asChild>
                            <time
                                dateTime={comment.created_at}
                                className="shrink-0 text-xs text-muted-foreground"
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
                        <span className="shrink-0 text-xs text-muted-foreground">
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
                    <RichTextContent
                        markdown={comment.body}
                        className="break-words"
                    />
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

function UserAvatar({ name }: { name: string }) {
    const getInitials = useInitials();

    return (
        <Avatar className="size-8">
            <AvatarFallback className="text-xs font-medium">
                {getInitials(name)}
            </AvatarFallback>
        </Avatar>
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
        if (editor === null || editor.isEmpty || isPosting) {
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
        <div className="flex gap-3">
            <UserAvatar name={auth.user.name} />

            <CommentEditor
                editor={editor}
                submitLabel="Comment"
                isSubmitting={isPosting}
                error={error}
                onSubmit={post}
                className="min-w-0 flex-1"
            />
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
        if (editor === null || editor.isEmpty || isSaving) {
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
            submitLabel="Save"
            isSubmitting={isSaving}
            error={error}
            onSubmit={save}
            onCancel={onDone}
        />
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
 * The comment box: the editor, with a bubble menu for formatting selected text, and the buttons below it. Esc cancels an edit, and
 * leaves a draft new Comment by moving focus out of the editor.
 */
function CommentEditor({
    editor,
    submitLabel,
    isSubmitting,
    error,
    onSubmit,
    onCancel,
    className,
}: {
    editor: Editor | null;
    submitLabel: string;
    isSubmitting: boolean;
    error?: string;
    onSubmit: () => void;
    onCancel?: () => void;
    className?: string;
}) {
    const isEmpty =
        useEditorState({
            editor,
            selector: ({ editor: current }) => current?.isEmpty ?? true,
        }) ?? true;
    const modifierKey = /Mac|iPhone|iPad/.test(navigator.userAgent)
        ? '⌘'
        : 'Ctrl';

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
            <div className="rounded-lg border bg-background shadow-xs transition-[color,box-shadow] focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50">
                {editor !== null && <BubbleMenu editor={editor} />}

                <EditorContent
                    editor={editor}
                    data-preset="block"
                    className="block-editor-content editorcn-content text-sm [&_.ProseMirror]:min-h-16! [&_.ProseMirror]:px-3! [&_.ProseMirror]:py-2!"
                />

                <div className="flex items-center justify-end gap-2 px-2 pb-2">
                    <KbdGroup className="hidden text-muted-foreground sm:inline-flex">
                        <Kbd>{modifierKey}</Kbd>
                        <Kbd>Enter</Kbd>
                    </KbdGroup>

                    {onCancel !== undefined && (
                        <Button
                            size="sm"
                            variant="ghost"
                            onClick={onCancel}
                            disabled={isSubmitting}
                        >
                            Cancel
                        </Button>
                    )}

                    <Button
                        size="sm"
                        onClick={onSubmit}
                        disabled={isEmpty || isSubmitting}
                    >
                        {submitLabel}
                    </Button>
                </div>
            </div>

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
