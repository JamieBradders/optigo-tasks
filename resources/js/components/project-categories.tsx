import { router, useForm } from '@inertiajs/react';
import type { FormEvent, RefObject } from 'react';
import { useRef, useState } from 'react';
import CategoryController from '@/actions/App/Http/Controllers/CategoryController';
import { CategoryChip, CategorySwatch } from '@/components/category-chip';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import {
    AddPanel,
    BUTTON_CLASSES,
    FIELD_CLASSES,
    ListIntro,
    RowAction,
    RowActions,
    SettingsTable,
} from '@/components/settings-parts';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type {
    Category,
    CategoryColor,
    CategoryColorOption,
    ProjectSummary,
} from '@/types';

/**
 * The Project's Categories in its settings, where any Member can create, rename, recolour and delete them.
 */
export default function ProjectCategories({
    project,
    categories,
    colors,
    nextColor,
}: {
    project: ProjectSummary;
    categories: Category[];
    colors: CategoryColorOption[];
    nextColor: CategoryColor;
}) {
    return (
        <>
            <ListIntro
                description="Coloured labels for grouping tasks in this project."
                action="New category"
            >
                {(close) => (
                    <CreateCategoryForm
                        project={project}
                        colors={colors}
                        defaultColor={nextColor}
                        onClose={close}
                    />
                )}
            </ListIntro>

            {categories.length > 0 && (
                <SettingsTable
                    columns={['Category', 'Colour']}
                    phoneColumnClass="max-md:w-28"
                    hasActions
                >
                    {categories.map((category) => (
                        <CategoryRow
                            key={category.id}
                            project={project}
                            category={category}
                            colors={colors}
                        />
                    ))}
                </SettingsTable>
            )}
        </>
    );
}

/**
 * A choice of colour from the palette, each shown as its dot and name.
 */
function CategoryColorSelect({
    colors,
    value,
    onChange,
    className,
    'aria-label': ariaLabel,
}: {
    colors: CategoryColorOption[];
    value: CategoryColor;
    onChange: (color: CategoryColor) => void;
    className?: string;
    'aria-label': string;
}) {
    return (
        <Select
            value={value}
            onValueChange={(color) => onChange(color as CategoryColor)}
        >
            <SelectTrigger
                aria-label={ariaLabel}
                className={cn(
                    'rounded-md px-2 max-md:data-[size=default]:h-11 [&>svg]:size-3.5 [&>svg]:opacity-100',
                    className,
                )}
            >
                <SelectValue />
            </SelectTrigger>

            <SelectContent align="start">
                {colors.map((color) => (
                    <SelectItem key={color.value} value={color.value}>
                        <CategorySwatch color={color.value} />
                        {color.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function CreateCategoryForm({
    project,
    colors,
    defaultColor,
    onClose,
}: {
    project: ProjectSummary;
    colors: CategoryColorOption[];
    defaultColor: CategoryColor;
    onClose: () => void;
}) {
    const form = useForm<{ name: string; color: CategoryColor }>({
        name: '',
        color: defaultColor,
    });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.post(CategoryController.store.url(project), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <AddPanel
            onSubmit={submit}
            error={
                <InputError
                    id="category-error"
                    message={form.errors.name ?? form.errors.color}
                    className="mt-2"
                />
            }
        >
            <Input
                value={form.data.name}
                onChange={(event) => form.setData('name', event.target.value)}
                required
                maxLength={50}
                autoFocus
                autoComplete="off"
                placeholder="Name, such as Bug"
                aria-label="Category name"
                aria-invalid={form.errors.name !== undefined}
                aria-describedby="category-error"
                className={cn(
                    FIELD_CLASSES,
                    'w-auto flex-[1_1_180px] max-md:basis-full',
                )}
            />

            <CategoryColorSelect
                colors={colors}
                value={form.data.color}
                onChange={(color) => form.setData('color', color)}
                aria-label="Colour"
                className="border-field-border bg-background data-[size=default]:h-8.5 max-md:mr-auto dark:bg-background dark:hover:bg-background"
            />

            <Button
                type="button"
                variant="ghost"
                onClick={onClose}
                className={cn(BUTTON_CLASSES, 'px-2.5')}
            >
                Cancel
            </Button>

            <Button
                type="submit"
                disabled={form.processing}
                className={BUTTON_CLASSES}
            >
                Add category
            </Button>
        </AddPanel>
    );
}

function CategoryRow({
    project,
    category,
    colors,
}: {
    project: ProjectSummary;
    category: Category;
    colors: CategoryColorOption[];
}) {
    const triggerRef = useRef<HTMLButtonElement>(null);
    const nameRef = useRef<HTMLInputElement>(null);
    const [isRenaming, setIsRenaming] = useState(false);
    const [isConfirming, setIsConfirming] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const stopRenaming = (): void => {
        setIsRenaming(false);
        triggerRef.current?.focus();
    };

    const recolour = (color: CategoryColor): void => {
        router.patch(
            CategoryController.update.url([project, category]),
            { name: category.name, color },
            { preserveScroll: true },
        );
    };

    const deleteCategory = (): void => {
        router.delete(CategoryController.destroy.url([project, category]), {
            preserveScroll: true,
            onStart: () => setIsDeleting(true),
            onSuccess: () => setIsConfirming(false),
            onFinish: () => setIsDeleting(false),
        });
    };

    return (
        <tr>
            <th scope="row">
                {isRenaming ? (
                    <RenameCategoryForm
                        project={project}
                        category={category}
                        nameRef={nameRef}
                        onClose={stopRenaming}
                    />
                ) : (
                    <CategoryChip category={category} />
                )}
            </th>
            <td>
                <CategoryColorSelect
                    colors={colors}
                    value={category.color}
                    onChange={recolour}
                    aria-label={`Colour of ${category.name}`}
                    className="-ml-2 border-transparent hover:bg-accent data-[size=default]:h-7.5 dark:bg-transparent dark:hover:bg-accent"
                />
            </td>
            <td>
                <RowActions
                    name={category.name}
                    triggerRef={triggerRef}
                    onCloseAutoFocus={(event) => {
                        // Choosing Rename opens the field, which the closing menu would otherwise take focus from.
                        if (nameRef.current) {
                            event.preventDefault();
                            nameRef.current.focus();
                        }
                    }}
                >
                    {isRenaming ? (
                        <RowAction onSelect={() => setIsRenaming(false)}>
                            Cancel renaming
                        </RowAction>
                    ) : (
                        <RowAction onSelect={() => setIsRenaming(true)}>
                            Rename
                        </RowAction>
                    )}
                    <RowAction
                        variant="destructive"
                        onSelect={() => setIsConfirming(true)}
                    >
                        Delete
                    </RowAction>
                </RowActions>

                <ConfirmDialog
                    open={isConfirming}
                    onOpenChange={setIsConfirming}
                    returnFocusTo={triggerRef}
                    title={`Delete the ${category.name} category?`}
                    description="It’s removed from every task that has it. The tasks themselves stay."
                    action="Delete category"
                    onConfirm={deleteCategory}
                    disabled={isDeleting}
                />
            </td>
        </tr>
    );
}

/**
 * The field that takes the place of a Category's tag while it is renamed. Escape gives up.
 */
function RenameCategoryForm({
    project,
    category,
    nameRef,
    onClose,
}: {
    project: ProjectSummary;
    category: Category;
    nameRef: RefObject<HTMLInputElement | null>;
    onClose: () => void;
}) {
    const form = useForm({ name: category.name });
    const errorId = `category-${category.id}-error`;

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (form.data.name === category.name) {
            onClose();

            return;
        }

        // The colour is sent as it currently is, since it can change while the name is being edited.
        form.transform((data) => ({ ...data, color: category.color }));
        form.patch(CategoryController.update.url([project, category]), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <form
            onSubmit={submit}
            onKeyDown={(event) => {
                if (event.key === 'Escape') {
                    onClose();
                }
            }}
            className="pr-2"
        >
            <div className="flex flex-wrap gap-1">
                <Input
                    ref={nameRef}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    required
                    maxLength={50}
                    autoComplete="off"
                    aria-label={`New name for ${category.name}`}
                    aria-invalid={form.errors.name !== undefined}
                    aria-describedby={errorId}
                    className={cn(FIELD_CLASSES, 'w-auto flex-[0_1_220px]')}
                />

                <Button
                    type="submit"
                    variant="ghost"
                    disabled={form.processing}
                    className={cn(BUTTON_CLASSES, 'px-2.5 font-medium')}
                >
                    Save
                </Button>
            </div>

            <InputError
                id={errorId}
                message={form.errors.name}
                className="mt-2"
            />
        </form>
    );
}
