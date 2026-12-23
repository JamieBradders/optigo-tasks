import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/**
 * The box around a rich text editor. Its border turns blue while anything in it has focus. It clips nothing, so an editor's menus and drag
 * handle can hang outside it.
 */
export function EditorBox({
    className,
    children,
}: {
    className?: string;
    children: ReactNode;
}) {
    return (
        <div
            data-slot="editor-box"
            className={cn(
                'rounded-lg border border-input bg-background transition-[color,box-shadow] focus-within:border-ring focus-within:ring-1 focus-within:ring-ring',
                className,
            )}
        >
            {children}
        </div>
    );
}

/** Cancel and Save, at the bottom right of an editor's box. */
export function EditorActions({
    canSave,
    isSaving,
    onSave,
    onCancel,
}: {
    canSave: boolean;
    isSaving: boolean;
    onSave: () => void;
    onCancel: () => void;
}) {
    return (
        <div className="flex justify-end gap-1 px-3.25 pt-1 pb-2.5">
            <Button variant="ghost" onClick={onCancel} disabled={isSaving}>
                Cancel
            </Button>
            <Button onClick={onSave} disabled={isSaving || !canSave}>
                Save
            </Button>
        </div>
    );
}
