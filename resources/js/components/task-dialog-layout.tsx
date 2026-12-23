import { CircleCheck, Tag, User } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ComponentProps, ReactNode } from 'react';
import InputError from '@/components/input-error';
import {
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import type { ProjectSummary } from '@/types';

/**
 * The layout shared by the Task dialog and the new Task dialog: "Project name / name" at the top, a body that scrolls, and a footer that
 * stays in view.
 */
export function TaskDialogLayout({
    project,
    name,
    footer,
    children,
    ...props
}: Omit<
    ComponentProps<typeof DialogContent>,
    'className' | 'aria-describedby'
> & {
    project: ProjectSummary;
    name: string;
    footer: ReactNode;
}) {
    return (
        <DialogContent
            {...props}
            className="top-18 flex max-h-[calc(100dvh-9rem)] translate-y-0 flex-col gap-0 p-0 outline-none sm:max-w-[min(720px,calc(100%-2.5rem))]"
            aria-describedby={undefined}
        >
            <DialogHeader className="pt-3 pr-14 pl-6">
                <DialogTitle className="flex h-8 min-w-0 items-center gap-1.5 text-[13px] leading-normal font-normal text-muted-foreground">
                    <span className="truncate">{project.name}</span>
                    <span className="text-separator" aria-hidden>
                        /
                    </span>
                    <span className="shrink-0">{name}</span>
                </DialogTitle>
            </DialogHeader>

            <div className="flex-1 overflow-y-auto px-10 pt-7 pb-9 sm:px-16">
                {children}
            </div>

            <DialogFooter className="flex-row flex-wrap items-center justify-between border-t py-2 pr-3.5 pl-6 text-[13px] sm:justify-between">
                {footer}
            </DialogFooter>
        </DialogContent>
    );
}

/**
 * A Task's title, as a large heading that can be typed in. It wraps on to more lines, but never holds a line break.
 */
export function TaskTitleField({
    id,
    onChange,
    error,
    ...props
}: Omit<
    ComponentProps<'textarea'>,
    'id' | 'onChange' | 'className' | 'rows' | 'maxLength' | 'aria-invalid'
> & {
    id: string;
    onChange: (title: string) => void;
    error: string | undefined;
}) {
    return (
        <div className="grid gap-1">
            <Label htmlFor={id} className="sr-only">
                Title
            </Label>

            <textarea
                {...props}
                id={id}
                onChange={(event) =>
                    onChange(event.target.value.replace(/[\r\n]+/g, ' '))
                }
                rows={1}
                maxLength={255}
                aria-invalid={error !== undefined}
                className="-mx-2.25 -my-1.25 field-sizing-content resize-none rounded-md border border-transparent bg-transparent px-2 py-1 text-[28px] leading-tight font-bold tracking-[-0.025em] break-words transition-[color,box-shadow] outline-none placeholder:text-muted-foreground hover:border-input focus-visible:border-ring focus-visible:ring-1 focus-visible:ring-ring aria-invalid:border-destructive"
            />

            <InputError message={error} />
        </div>
    );
}

/**
 * The rows for a Task's Status, Assignees and Categories. Each control's id must be the prefix and the row's name, such as `task-status`,
 * so that its label names it.
 */
export function TaskProperties({
    idPrefix,
    status,
    assignees,
    categories,
    errors = {},
}: {
    idPrefix: string;
    status: ReactNode;
    assignees: ReactNode;
    categories: ReactNode;
    errors?: { status?: string; assignees?: string; categories?: string };
}) {
    return (
        <dl className="mt-4.5 grid gap-2 text-sm">
            <TaskProperty
                icon={CircleCheck}
                label="Status"
                htmlFor={`${idPrefix}-status`}
                error={errors.status}
            >
                {status}
            </TaskProperty>

            <TaskProperty
                icon={User}
                label="Assignees"
                htmlFor={`${idPrefix}-assignees`}
                error={errors.assignees}
            >
                {assignees}
            </TaskProperty>

            <TaskProperty
                icon={Tag}
                label="Categories"
                htmlFor={`${idPrefix}-categories`}
                error={errors.categories}
            >
                {categories}
            </TaskProperty>
        </dl>
    );
}

/**
 * One of the Task's properties: an icon and a label, then its value, with any error below it.
 */
function TaskProperty({
    icon: Icon,
    label,
    htmlFor,
    error,
    children,
}: {
    icon: LucideIcon;
    label: string;
    htmlFor: string;
    error: string | undefined;
    children: ReactNode;
}) {
    return (
        <div className="grid min-h-8.5 grid-cols-[132px_minmax(0,1fr)] items-center">
            <dt className="text-muted-foreground">
                <Label
                    htmlFor={htmlFor}
                    className="flex items-center gap-2 font-normal"
                >
                    <Icon className="size-4 shrink-0" aria-hidden />
                    {label}
                </Label>
            </dt>
            <dd className="min-w-0">
                {children}
                <InputError message={error} />
            </dd>
        </div>
    );
}
