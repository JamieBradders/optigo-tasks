import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CategoryController from '@/actions/App/Http/Controllers/CategoryController';
import { CategoryChip, CategorySwatch } from '@/components/category-chip';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type {
    Category,
    CategoryColor,
    CategoryColorOption,
    ProjectSummary,
} from '@/types';

type ProjectCategoriesProps = {
    project: ProjectSummary;
    categories: Category[];
    colors: CategoryColorOption[];
    nextColor: CategoryColor;
};

/**
 * The id of the Categories section in the Project's settings, for linking straight to it.
 */
export const CATEGORIES_SECTION_ID = 'categories';

/**
 * The Project's Categories in its settings, where any Member can create, rename, recolour and delete them.
 */
export default function ProjectCategories({
    project,
    categories,
    colors,
    nextColor,
}: ProjectCategoriesProps) {
    return (
        <div id={CATEGORIES_SECTION_ID} className="space-y-6">
            <Heading
                variant="small"
                title="Categories"
                description="Coloured markers for grouping this project's tasks"
            />

            {/* Starting afresh once a Category is created moves the colour on to the palette's next one. */}
            <CreateCategoryForm
                key={nextColor}
                project={project}
                colors={colors}
                defaultColor={nextColor}
            />

            {categories.length > 0 && (
                <ul className="divide-y rounded-lg border">
                    {categories.map((category) => (
                        <CategoryRow
                            key={category.id}
                            project={project}
                            category={category}
                            colors={colors}
                        />
                    ))}
                </ul>
            )}
        </div>
    );
}

/**
 * A choice of colour from the palette, each shown as its swatch.
 */
function CategoryColorSelect({
    id,
    colors,
    value,
    onChange,
    disabled,
    'aria-label': ariaLabel,
}: {
    id?: string;
    colors: CategoryColorOption[];
    value: CategoryColor;
    onChange: (color: CategoryColor) => void;
    disabled?: boolean;
    'aria-label'?: string;
}) {
    return (
        <Select
            value={value}
            onValueChange={(color) => onChange(color as CategoryColor)}
            disabled={disabled}
        >
            <SelectTrigger id={id} className="w-32" aria-label={ariaLabel}>
                <SelectValue />
            </SelectTrigger>

            <SelectContent>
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
}: {
    project: ProjectSummary;
    colors: CategoryColorOption[];
    defaultColor: CategoryColor;
}) {
    const form = useForm<{ name: string; color: CategoryColor }>({
        name: '',
        color: defaultColor,
    });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.post(CategoryController.store.url(project), {
            preserveScroll: true,
            onSuccess: () => form.reset('name'),
        });
    };

    return (
        <form onSubmit={submit} className="grid gap-2">
            <Label htmlFor="category-name">New category</Label>

            <div className="flex gap-2">
                <Input
                    id="category-name"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    required
                    maxLength={50}
                    autoComplete="off"
                    placeholder="e.g. Bug"
                />

                <CategoryColorSelect
                    colors={colors}
                    value={form.data.color}
                    onChange={(color) => form.setData('color', color)}
                    aria-label="Colour"
                />

                <Button
                    type="submit"
                    disabled={form.processing || form.data.name.trim() === ''}
                    data-test="create-category-button"
                >
                    Add
                </Button>
            </div>

            <InputError message={form.errors.name ?? form.errors.color} />
        </form>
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
    const [isRenaming, setIsRenaming] = useState(false);
    const [isRecolouring, setIsRecolouring] = useState(false);
    // The form holds only the name: the colour is sent as it currently is, since it may have changed since the row was shown.
    const form = useForm({ name: category.name });
    const url = CategoryController.update.url([project, category]);

    const stopRenaming = (): void => {
        setIsRenaming(false);
        form.reset();
        form.clearErrors();
    };

    const rename = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.transform((data) => ({ ...data, color: category.color }));
        form.patch(url, {
            preserveScroll: true,
            onSuccess: () => {
                setIsRenaming(false);
                form.setDefaults();
            },
        });
    };

    const recolour = (color: CategoryColor): void => {
        router.patch(
            url,
            { name: category.name, color },
            {
                preserveScroll: true,
                onStart: () => setIsRecolouring(true),
                onFinish: () => setIsRecolouring(false),
            },
        );
    };

    return (
        <li className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 text-sm">
            {isRenaming ? (
                <form
                    onSubmit={rename}
                    className="grid min-w-0 flex-1 gap-2"
                    onKeyDown={(event) => {
                        if (event.key === 'Escape') {
                            stopRenaming();
                        }
                    }}
                >
                    <Label
                        htmlFor={`category-${category.id}-name`}
                        className="sr-only"
                    >
                        Name of {category.name}
                    </Label>

                    <div className="flex gap-2">
                        <Input
                            id={`category-${category.id}-name`}
                            value={form.data.name}
                            onChange={(event) =>
                                form.setData('name', event.target.value)
                            }
                            required
                            maxLength={50}
                            autoComplete="off"
                            autoFocus
                            className="h-8"
                        />

                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing || !form.isDirty}
                        >
                            Save
                        </Button>

                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            onClick={stopRenaming}
                        >
                            Cancel
                        </Button>
                    </div>

                    <InputError message={form.errors.name} />
                </form>
            ) : (
                <div className="min-w-0 flex-1">
                    <CategoryChip category={category} />
                </div>
            )}

            <div className="flex items-center gap-2">
                <CategoryColorSelect
                    colors={colors}
                    value={category.color}
                    onChange={recolour}
                    disabled={isRecolouring}
                    aria-label={`Colour of ${category.name}`}
                />

                {!isRenaming && (
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={() => setIsRenaming(true)}
                        data-test="rename-category-button"
                    >
                        Rename
                    </Button>
                )}

                <DeleteCategory project={project} category={category} />
            </div>
        </li>
    );
}

function DeleteCategory({
    project,
    category,
}: {
    project: ProjectSummary;
    category: Category;
}) {
    const [isConfirming, setIsConfirming] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const deleteCategory = (): void => {
        router.delete(CategoryController.destroy.url([project, category]), {
            preserveScroll: true,
            onStart: () => setIsDeleting(true),
            onSuccess: () => setIsConfirming(false),
            onFinish: () => setIsDeleting(false),
        });
    };

    return (
        <Dialog open={isConfirming} onOpenChange={setIsConfirming}>
            <DialogTrigger asChild>
                <Button
                    variant="ghost"
                    size="sm"
                    className="text-destructive hover:text-destructive"
                    data-test="delete-category-button"
                >
                    Delete
                </Button>
            </DialogTrigger>

            <DialogContent>
                <DialogTitle>Delete the {category.name} category?</DialogTitle>
                <DialogDescription>
                    It will be removed from every task that has it. The tasks
                    themselves are not affected.
                </DialogDescription>

                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="secondary">Cancel</Button>
                    </DialogClose>

                    <Button
                        variant="destructive"
                        onClick={deleteCategory}
                        disabled={isDeleting}
                        data-test="confirm-delete-category-button"
                    >
                        Delete category
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
