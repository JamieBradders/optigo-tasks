import { Ellipsis, Plus } from 'lucide-react';
import type { ComponentProps, ReactNode, Ref } from 'react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { cn } from '@/lib/utils';

/** The size and shape of a field in settings. */
export const FIELD_CLASSES =
    'h-8.5 rounded-md bg-background px-2.75 max-md:h-11';

/** The size of a button in settings, which is easy to tap on a phone. */
export const BUTTON_CLASSES = 'max-md:h-11';

/**
 * One setting: its name and an explanation on the left, and its control or value on the right. They stack when space runs out.
 */
export function SettingRow({
    label,
    description,
    children,
}: {
    label: ReactNode;
    description?: string;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-wrap gap-x-10 gap-y-2.5 border-b py-6 text-sm">
            <div className="max-w-[280px] flex-[1_1_220px]">
                {label}
                {description && (
                    <p className="mt-0.5 text-[13px] text-muted-foreground">
                        {description}
                    </p>
                )}
            </div>

            <div className="min-w-0 flex-[999_1_300px]">{children}</div>
        </div>
    );
}

/**
 * The buttons at the end of a form of settings. Show them only once something has changed.
 */
export function SaveActions({
    processing,
    onCancel,
}: {
    processing: boolean;
    onCancel: () => void;
}) {
    return (
        <div className="flex justify-end gap-1 border-b py-4">
            <Button
                type="button"
                variant="ghost"
                onClick={onCancel}
                disabled={processing}
                className={cn(BUTTON_CLASSES, 'px-2.5')}
            >
                Cancel
            </Button>

            <Button
                type="submit"
                disabled={processing}
                className={BUTTON_CLASSES}
            >
                Save changes
            </Button>
        </div>
    );
}

/**
 * The start of a tab that lists things: a sentence about them, and a button that opens the form for adding one. The button is hidden
 * while the form is open, and takes focus back once it closes.
 */
export function ListIntro({
    description,
    action,
    children,
}: {
    description: string;
    /** The button's name. Left out for someone who may not add anything. */
    action?: string;
    /** The form, given a function that closes it. */
    children?: (close: () => void) => ReactNode;
}) {
    const [isOpen, setIsOpen] = useState(false);
    const [hasOpened, setHasOpened] = useState(false);

    const open = (): void => {
        setIsOpen(true);
        setHasOpened(true);
    };

    return (
        <>
            <div className="flex flex-wrap items-center justify-between gap-x-6 gap-y-3 py-5 text-sm">
                <p className="text-muted-foreground">{description}</p>

                {action && !isOpen && (
                    <Button
                        onClick={open}
                        autoFocus={hasOpened}
                        className={cn(
                            BUTTON_CLASSES,
                            'gap-1.5 has-[>svg]:pr-3 has-[>svg]:pl-2.25',
                        )}
                    >
                        <Plus />
                        {action}
                    </Button>
                )}
            </div>

            {action && isOpen && children?.(() => setIsOpen(false))}
        </>
    );
}

/**
 * The panel a form for adding something opens in, above the table. Its error goes below the fields.
 */
export function AddPanel({
    error,
    children,
    ...props
}: ComponentProps<'form'> & { error?: ReactNode }) {
    return (
        <form {...props} className="mb-4 rounded-[10px] bg-muted p-3.5">
            <div className="flex flex-wrap items-center justify-end gap-2">
                {children}
            </div>
            {error}
        </form>
    );
}

/**
 * The table of a tab that lists things: a wide column, a narrower one, then each row's menu.
 */
export function SettingsTable({
    columns,
    phoneColumnClass = 'max-md:w-22',
    hasActions,
    children,
}: {
    columns: [string, string];
    /** The narrower column's width on a phone. */
    phoneColumnClass?: string;
    hasActions: boolean;
    children: ReactNode;
}) {
    const headingClasses = 'border-b pb-2 text-left font-medium';

    return (
        <table className="w-full table-fixed border-separate border-spacing-0 text-sm [&_tbody_:is(td,th)]:border-b [&_tbody_:is(td,th)]:py-3 [&_tbody_:is(td,th)]:text-left [&_tbody_:is(td,th)]:font-normal">
            <thead className="text-xs text-muted-foreground">
                <tr>
                    <th scope="col" className={headingClasses}>
                        {columns[0]}
                    </th>
                    <th
                        scope="col"
                        className={cn(
                            headingClasses,
                            'w-[24%]',
                            phoneColumnClass,
                        )}
                    >
                        {columns[1]}
                    </th>
                    {hasActions && (
                        <th
                            scope="col"
                            className={cn(
                                headingClasses,
                                'w-[10%] max-md:w-11',
                            )}
                        >
                            <span className="sr-only">Actions</span>
                        </th>
                    )}
                </tr>
            </thead>
            <tbody>{children}</tbody>
        </table>
    );
}

/**
 * The "…" menu at the end of a row, named for what the row shows.
 */
export function RowActions({
    name,
    triggerRef,
    onCloseAutoFocus,
    children,
}: {
    name: string;
    triggerRef: Ref<HTMLButtonElement>;
    /** Called as the menu closes. Prevent its default to focus something other than the menu's button. */
    onCloseAutoFocus?: (event: Event) => void;
    children: ReactNode;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    ref={triggerRef}
                    variant="ghost"
                    size="icon"
                    aria-label={`Actions for ${name}`}
                    className="ml-auto flex text-muted-foreground max-md:size-11"
                >
                    <Ellipsis />
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent
                align="end"
                onCloseAutoFocus={onCloseAutoFocus}
                className="min-w-40 rounded-lg border-0 shadow-menu"
            >
                {children}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export function RowAction({
    className,
    ...props
}: ComponentProps<typeof DropdownMenuItem>) {
    return (
        <DropdownMenuItem
            className={cn('h-8 rounded-[5px] px-2.5', className)}
            {...props}
        />
    );
}

/**
 * The last row of a tab, for deleting or leaving something. Its button opens a confirmation.
 */
export function DestructiveRow({
    title,
    description,
    buttonRef,
    onClick,
}: {
    title: string;
    description: string;
    /** The button, for the confirmation to return focus to. */
    buttonRef: Ref<HTMLButtonElement>;
    onClick: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center justify-between gap-x-10 gap-y-3 py-6 text-sm">
            <div className="flex-[1_1_300px]">
                <h2 className="font-medium">{title}</h2>
                <p className="mt-0.5 text-[13px] text-muted-foreground">
                    {description}
                </p>
            </div>

            <Button
                ref={buttonRef}
                variant="outline"
                onClick={onClick}
                className={cn(BUTTON_CLASSES, 'px-2.5 text-danger-text')}
            >
                {title}
            </Button>
        </div>
    );
}
