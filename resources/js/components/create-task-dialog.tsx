import { useForm } from '@inertiajs/react';
import type { KeyboardEvent } from 'react';
import { useRef, useState } from 'react';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import InputError from '@/components/input-error';
import {
    closeEditorMenuOnEscape,
    RichTextEditor,
    useIsUploadingImages,
    useRichTextEditor,
} from '@/components/rich-text-editor';
import { AssigneePicker } from '@/components/task-assignees';
import { CategoryPicker } from '@/components/task-categories';
import { StatusSelect } from '@/components/task-status';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Kbd, KbdGroup } from '@/components/ui/kbd';
import { Label } from '@/components/ui/label';
import { isUploadingImages, projectImageUploader } from '@/lib/image-uploads';
import { modifierKeyLabel } from '@/lib/utils';
import type {
    Category,
    ProjectMember,
    ProjectSummary,
    StatusOption,
} from '@/types';

/** The Status a new Task starts in unless another is chosen. */
const DEFAULT_STATUS = 'todo';

/** The key that opens the Create Task dialog from the board. */
export const CREATE_TASK_SHORTCUT_KEY = 'c';

/** Elements that take typed keys, or own the keys pressed in them, so a C pressed there is not the shortcut. */
const KEY_OWNING_ELEMENTS =
    'input, textarea, select, [role="dialog"], [role="alertdialog"], [role="menu"], [role="listbox"]';

/**
 * Whether a key press is the C shortcut that opens the Create Task dialog: a plain C, pressed while focus is not in a text input, an
 * editor, or a dialog or menu that is already open.
 */
export function isCreateTaskShortcut(event: globalThis.KeyboardEvent): boolean {
    if (
        event.key.toLowerCase() !== CREATE_TASK_SHORTCUT_KEY ||
        event.metaKey ||
        event.ctrlKey ||
        event.altKey ||
        event.repeat ||
        event.isComposing ||
        event.defaultPrevented
    ) {
        return false;
    }

    const target = event.target;

    if (!(target instanceof HTMLElement)) {
        return true;
    }

    return (
        !target.isContentEditable &&
        target.closest(KEY_OWNING_ELEMENTS) === null
    );
}

/**
 * A dialog for creating a Task in a Project with every field filled in up front. Only the title is required. ⌘/Ctrl+Enter creates the
 * Task at the top of its Status column, and Esc cancels.
 */
export function CreateTaskDialog({
    project,
    members,
    categories,
    statuses,
    open,
    onOpenChange,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    // The form stays rendered while the dialog animates closed, then unmounts, so the next Task starts from an empty form.
    const [isMounted, setIsMounted] = useState(open);

    if (open && !isMounted) {
        setIsMounted(true);
    }

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            {isMounted && (
                <CreateTaskDialogContent
                    project={project}
                    members={members}
                    categories={categories}
                    statuses={statuses}
                    onCreated={() => onOpenChange(false)}
                    onClosed={() => {
                        if (!open) {
                            setIsMounted(false);
                        }
                    }}
                />
            )}
        </Dialog>
    );
}

function CreateTaskDialogContent({
    project,
    members,
    categories,
    statuses,
    onCreated,
    onClosed,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    onCreated: () => void;
    onClosed: () => void;
}) {
    const form = useForm<{
        title: string;
        status: string;
        assignees: ProjectMember[];
        categories: Category[];
    }>({
        title: '',
        status: DEFAULT_STATUS,
        assignees: [],
        categories: [],
    });
    const editor = useRichTextEditor({
        markdown: '',
        placeholder: "Add a description, or press '/' for commands…",
        uploadImage: projectImageUploader(project),
        members,
        autofocus: false,
    });
    const isUploading = useIsUploadingImages(editor);
    const titleInput = useRef<HTMLTextAreaElement>(null);

    // The server names an Assignee or Category it refused by its place in the list, such as `assignee_ids.1`.
    const errors = form.errors as Record<string, string | undefined>;
    const firstErrorFor = (field: string): string | undefined =>
        Object.entries(errors).find(
            ([key]) => key === field || key.startsWith(`${field}.`),
        )?.[1];

    const create = (): void => {
        if (form.processing || isUploadingImages(editor)) {
            return;
        }

        form.transform(({ title, status, assignees, categories }) => ({
            title,
            status,
            description: editor?.getMarkdown() ?? '',
            assignee_ids: assignees.map((assignee) => assignee.id),
            category_ids: categories.map((category) => category.id),
        }));

        form.post(TaskController.store.url(project), {
            only: ['tasks'],
            preserveScroll: true,
            preserveState: true,
            onSuccess: onCreated,
            onError: (errors) => {
                if (errors.title !== undefined) {
                    titleInput.current?.focus();
                }
            },
        });
    };

    // Caught on the way down, so the description editor never sees it and adds a line break instead.
    const createOnModEnter = (event: KeyboardEvent<HTMLDivElement>): void => {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            event.stopPropagation();
            create();
        }
    };

    // A title is one line, so Enter moves on to the description rather than starting a new line.
    const moveToDescriptionOnEnter = (
        event: KeyboardEvent<HTMLTextAreaElement>,
    ): void => {
        if (event.key === 'Enter' && !event.metaKey && !event.ctrlKey) {
            event.preventDefault();
            editor?.commands.focus('start');
        }
    };

    // Esc closes the description's slash command menu, Mention menu or link field if one is open, and otherwise cancels.
    const keepEscapeForEditorMenus = (
        event: globalThis.KeyboardEvent,
    ): void => {
        if (closeEditorMenuOnEscape(editor, event)) {
            event.preventDefault();
        }
    };

    return (
        <DialogContent
            className="flex max-h-[calc(100dvh-4rem)] flex-col gap-0 p-0 outline-none sm:max-w-2xl"
            aria-describedby={undefined}
            onKeyDownCapture={createOnModEnter}
            onEscapeKeyDown={keepEscapeForEditorMenus}
            onCloseAutoFocus={onClosed}
            onOpenAutoFocus={(event) => {
                event.preventDefault();
                titleInput.current?.focus();
            }}
        >
            <DialogHeader className="border-b px-4 py-4 pr-12 text-left">
                <DialogTitle className="text-sm font-medium text-muted-foreground">
                    New task
                </DialogTitle>
            </DialogHeader>

            <div className="flex flex-1 flex-col gap-6 overflow-y-auto px-10 py-5">
                <div className="grid gap-1">
                    <Label htmlFor="new-task-title" className="sr-only">
                        Title
                    </Label>

                    <textarea
                        ref={titleInput}
                        id="new-task-title"
                        value={form.data.title}
                        onChange={(event) =>
                            form.setData(
                                'title',
                                event.target.value.replace(/[\r\n]+/g, ' '),
                            )
                        }
                        onKeyDown={moveToDescriptionOnEnter}
                        placeholder="Task title"
                        rows={1}
                        maxLength={255}
                        aria-invalid={errors.title !== undefined}
                        className="-mx-2 field-sizing-content resize-none rounded-md border border-transparent bg-transparent px-2 py-1 text-xl font-semibold break-words transition-[color,box-shadow] outline-none placeholder:text-muted-foreground hover:border-input focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20"
                    />

                    <InputError message={errors.title} />
                </div>

                <dl className="grid grid-cols-[6rem_1fr] items-center gap-y-3 text-sm">
                    <dt className="text-muted-foreground">
                        <Label
                            htmlFor="new-task-status"
                            className="font-normal"
                        >
                            Status
                        </Label>
                    </dt>
                    <dd>
                        <StatusSelect
                            id="new-task-status"
                            statuses={statuses}
                            value={form.data.status}
                            onChange={(status) =>
                                form.setData('status', status)
                            }
                        />
                        <InputError message={errors.status} />
                    </dd>

                    <dt className="text-muted-foreground">
                        <Label
                            htmlFor="new-task-assignees"
                            className="font-normal"
                        >
                            Assignees
                        </Label>
                    </dt>
                    <dd className="min-w-0">
                        <AssigneePicker
                            id="new-task-assignees"
                            members={members}
                            value={form.data.assignees}
                            onChange={(assignees) =>
                                form.setData('assignees', assignees)
                            }
                        />
                        <InputError message={firstErrorFor('assignee_ids')} />
                    </dd>

                    <dt className="text-muted-foreground">
                        <Label
                            htmlFor="new-task-categories"
                            className="font-normal"
                        >
                            Categories
                        </Label>
                    </dt>
                    <dd className="min-w-0">
                        <CategoryPicker
                            id="new-task-categories"
                            categories={categories}
                            value={form.data.categories}
                            onChange={(chosenCategories) =>
                                form.setData('categories', chosenCategories)
                            }
                        />
                        <InputError message={firstErrorFor('category_ids')} />
                    </dd>
                </dl>

                <section
                    aria-labelledby="new-task-description-heading"
                    className="grid gap-2"
                >
                    <h3
                        id="new-task-description-heading"
                        className="text-sm font-medium"
                    >
                        Description
                    </h3>

                    {/* The editor keeps a gutter on its left for the drag handle and add-block button, which hangs in the dialog's margin. */}
                    <div className="-ml-8 min-h-24">
                        <RichTextEditor editor={editor} />
                    </div>

                    <InputError message={errors.description} />
                </section>
            </div>

            <DialogFooter className="flex-row items-center justify-end gap-2 border-t px-4 py-3">
                <p className="mr-auto hidden items-center gap-1.5 text-xs text-muted-foreground sm:flex">
                    Tip: press
                    <KbdGroup>
                        <Kbd>{modifierKeyLabel()}</Kbd>
                        <Kbd>Enter</Kbd>
                    </KbdGroup>
                    to create the task quickly.
                </p>

                <DialogClose asChild>
                    <Button variant="ghost" size="sm">
                        Cancel
                    </Button>
                </DialogClose>

                <Button
                    size="sm"
                    onClick={create}
                    disabled={form.processing || isUploading}
                    aria-keyshortcuts="Meta+Enter Control+Enter"
                >
                    Create task
                </Button>
            </DialogFooter>
        </DialogContent>
    );
}
