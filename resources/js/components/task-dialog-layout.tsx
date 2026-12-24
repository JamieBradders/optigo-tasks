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
import { useVisibleArea } from '@/hooks/use-visible-area';
import { cn } from '@/lib/utils';
import type { ProjectSummary } from '@/types';

/**
 * The layout shared by the Task dialog and the new Task dialog: "Project name / name" at the top, a body that scrolls, and a footer that
 * stays in view. On a phone it fills the screen, or what the on-screen keyboard leaves of it, and its buttons are large enough to tap. A
 * footer that is no use while typing can be hidden while the keyboard is open, as there is little room left.
 */
export function TaskDialogLayout({
    project,
    name,
    footer,
    hidesFooterWhileTyping = false,
    children,
    ...props
}: Omit<
    ComponentProps<typeof DialogContent>,
    'className' | 'aria-describedby'
> & {
    project: ProjectSummary;
    name: string;
    footer: ReactNode;
    hidesFooterWhileTyping?: boolean;
}) {
    useVisibleArea();

    return (
        <DialogContent
            {...props}
            className={cn(
                'top-(--visible-top,0px) left-0 flex h-(--visible-height,100dvh) max-w-none translate-x-0 translate-y-0 flex-col gap-0 rounded-none p-0 transition-none outline-none sm:max-w-none',
                // An iPhone's keyboard is see-through and has round corners, so the background carries on down behind it.
                "max-md:after:absolute max-md:after:inset-x-0 max-md:after:top-full max-md:after:h-lvh max-md:after:bg-background max-md:after:content-['']",
                // Slides by the height of the screen, not its own, which is less while the keyboard is open.
                'max-md:duration-300 max-md:ease-out max-md:data-[state=closed]:fade-out-100 max-md:data-[state=closed]:zoom-out-100 max-md:data-[state=closed]:slide-out-to-bottom-[100lvh] max-md:data-[state=open]:fade-in-100 max-md:data-[state=open]:zoom-in-100 max-md:data-[state=open]:slide-in-from-bottom-[100lvh] max-md:motion-reduce:animate-none!',
                'md:top-18 md:left-1/2 md:h-auto md:max-h-[calc(100dvh-9rem)] md:max-w-[min(720px,calc(100%-2.5rem))] md:-translate-x-1/2 md:rounded-xl',
                // Matches the app's buttons, which all have a data-slot, but not the editor's, which size themselves.
                'max-md:[&_button[data-slot]]:min-h-11 max-md:[&_button[data-slot]]:min-w-11',
            )}
            // Safari on an iPhone fills the space behind the clock with the color of the first fixed element it finds at the top of the screen,
            // and keeps it. That must be the dialog, so on a phone the overlay covers the page instead, which cannot scroll meanwhile.
            //
            // To show a low field above the keyboard, Safari also moves the page up, and draws nothing of the dialog past the end of its own
            // screen. The page would show there, so once the dialog has slid in, the overlay hides the page with the dialog's background.
            overlayClassName="max-md:absolute max-md:data-[state=open]:after:absolute max-md:data-[state=open]:after:inset-0 max-md:data-[state=open]:after:animate-dialog-backing max-md:data-[state=open]:after:bg-background max-md:data-[state=open]:after:content-['']"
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

            {/* The space around the contents is inside what scrolls, not on it, or an editor's toolbar would stick above the space at the
                bottom. What is scrolled to on a touch screen stops clear of that toolbar. */}
            <div className="flex-1 scroll-py-4 overflow-y-auto [@media(hover:none)_and_(pointer:coarse)]:has-[.block-editor-bottom-bar]:scroll-pb-16">
                <div className="px-6 pt-4 pb-6 md:px-16 md:pt-7 md:pb-9">
                    {children}
                </div>
            </div>

            <DialogFooter
                className={cn(
                    'flex-row flex-wrap items-center justify-between border-t pt-2 pr-3.5 pb-[max(8px,env(safe-area-inset-bottom))] pl-6 text-[13px] sm:justify-between',
                    hidesFooterWhileTyping &&
                        'max-md:in-data-keyboard-open:hidden',
                )}
            >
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
        <dl className="mt-4.5 grid text-sm md:gap-2">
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
