import type { FormEvent, ReactNode, RefObject } from 'react';
import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

/**
 * A small dialog that confirms something which can't be undone or which affects other people. Cancel has focus first, and the other
 * button repeats the action's name. Any fields the action needs go in `children`, and submit with it.
 */
export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    action,
    cancelLabel = 'Cancel',
    onConfirm,
    returnFocusTo,
    disabled = false,
    children,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: ReactNode;
    action: string;
    cancelLabel?: string;
    onConfirm: () => void;
    /** The button to focus on closing. If the action removed it, focus goes to the page's current settings tab instead. */
    returnFocusTo: RefObject<HTMLElement | null>;
    disabled?: boolean;
    children?: ReactNode;
}) {
    const cancelRef = useRef<HTMLButtonElement>(null);

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();
        onConfirm();
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent
                showCloseButton={false}
                className="gap-0 sm:max-w-[420px]"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    cancelRef.current?.focus();
                }}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    (
                        returnFocusTo.current ??
                        document.querySelector<HTMLElement>(
                            '[data-slot="settings-tabs"] a[aria-current="page"]',
                        )
                    )?.focus();
                }}
            >
                <DialogTitle className="text-[19px] leading-[1.35] tracking-[-0.015em] wrap-anywhere">
                    {title}
                </DialogTitle>
                <DialogDescription className="mt-2 leading-[1.6] wrap-anywhere text-foreground">
                    {description}
                </DialogDescription>

                <form onSubmit={submit}>
                    {children && <div className="mt-4">{children}</div>}

                    <div className="mt-6 flex justify-end gap-1">
                        <DialogClose asChild>
                            <Button
                                ref={cancelRef}
                                type="button"
                                variant="ghost"
                                className="px-2.5 max-md:h-11"
                            >
                                {cancelLabel}
                            </Button>
                        </DialogClose>

                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={disabled}
                            className="max-md:h-11"
                        >
                            {action}
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}
