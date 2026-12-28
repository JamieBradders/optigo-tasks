import { useForm } from '@inertiajs/react';
import type { KeyboardEvent } from 'react';
import { useRef, useState } from 'react';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import {
    closeEditorMenuOnEscape,
    closeSlashMenu,
    useIsUploadingImages,
    useRichTextEditor,
} from '@/components/rich-text-editor';
import { AssigneePicker } from '@/components/task-assignees';
import { CategoryPicker } from '@/components/task-categories';
import {
    TaskDescriptionBox,
    TaskDescriptionSection,
} from '@/components/task-description';
import {
    TaskDialogLayout,
    TaskProperties,
    TaskTitleField,
} from '@/components/task-dialog-layout';
import { StatusSelect } from '@/components/task-status';
import { Button } from '@/components/ui/button';
import { Dialog, DialogClose } from '@/components/ui/dialog';
import { Kbd, KbdGroup } from '@/components/ui/kbd';
import { isUploadingImages, projectImageUploader } from '@/lib/image-uploads';
import { modifierKeyLabel } from '@/lib/utils';
import type {
    Category,
    ProjectMember,
    ProjectSummary,
    StatusOption,
    StatusValue,
} from '@/types';

/** The Status a new Task starts in unless the board asks for another. */
const DEFAULT_STATUS: StatusValue = 'todo';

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
    initialStatus = DEFAULT_STATUS,
    open,
    onOpenChange,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    initialStatus?: StatusValue;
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
                    initialStatus={initialStatus}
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
    initialStatus,
    onCreated,
    onClosed,
}: {
    project: ProjectSummary;
    members: ProjectMember[];
    categories: Category[];
    statuses: StatusOption[];
    initialStatus: StatusValue;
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
        status: initialStatus,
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

        // Pressing the button closes the menu by itself, but the shortcut does not.
        if (editor !== null) {
            closeSlashMenu(editor);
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
        <TaskDialogLayout
            project={project}
            name="New task"
            onKeyDownCapture={createOnModEnter}
            onEscapeKeyDown={keepEscapeForEditorMenus}
            onCloseAutoFocus={onClosed}
            onOpenAutoFocus={(event) => {
                event.preventDefault();
                // The dialog is still sliding in on a phone, and Safari would scroll the page to where the title is just now.
                titleInput.current?.focus({ preventScroll: true });
            }}
            footer={
                <>
                    <p className="hidden items-center gap-1.5 text-muted-foreground md:flex">
                        Tip: press
                        <KbdGroup>
                            <Kbd>{modifierKeyLabel()}</Kbd>
                            <Kbd>Enter</Kbd>
                        </KbdGroup>
                        to create the task quickly.
                    </p>

                    <div className="ml-auto flex gap-1">
                        <DialogClose asChild>
                            <Button variant="ghost" className="text-[13px]">
                                Cancel
                            </Button>
                        </DialogClose>

                        <Button
                            className="text-[13px]"
                            onClick={create}
                            disabled={form.processing || isUploading}
                            aria-keyshortcuts="Meta+Enter Control+Enter"
                        >
                            Create task
                        </Button>
                    </div>
                </>
            }
        >
            <TaskTitleField
                ref={titleInput}
                id="new-task-title"
                value={form.data.title}
                onChange={(title) => form.setData('title', title)}
                onKeyDown={moveToDescriptionOnEnter}
                placeholder="Task title"
                error={errors.title}
            />

            <TaskProperties
                idPrefix="new-task"
                status={
                    <StatusSelect
                        id="new-task-status"
                        statuses={statuses}
                        value={form.data.status}
                        onChange={(status) => form.setData('status', status)}
                    />
                }
                assignees={
                    <AssigneePicker
                        id="new-task-assignees"
                        members={members}
                        value={form.data.assignees}
                        onChange={(assignees) =>
                            form.setData('assignees', assignees)
                        }
                    />
                }
                categories={
                    <CategoryPicker
                        id="new-task-categories"
                        categories={categories}
                        value={form.data.categories}
                        onChange={(chosenCategories) =>
                            form.setData('categories', chosenCategories)
                        }
                    />
                }
                errors={{
                    status: errors.status,
                    assignees: firstErrorFor('assignee_ids'),
                    categories: firstErrorFor('category_ids'),
                }}
            />

            <TaskDescriptionSection headingId="new-task-description-heading">
                <TaskDescriptionBox
                    editor={editor}
                    error={errors.description}
                />
            </TaskDescriptionSection>
        </TaskDialogLayout>
    );
}
