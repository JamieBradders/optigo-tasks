import { router } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import type { KeyboardEvent, PointerEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import TaskCategoryController from '@/actions/App/Http/Controllers/TaskCategoryController';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import { CategoryChips, CategorySwatch } from '@/components/category-chip';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { changeTask } from '@/lib/board';
import type {
    Category,
    ProjectSummary,
    TaskDetail,
    TasksByStatus,
} from '@/types';

/**
 * Keep the pointer from moving focus onto a menu item, so the search box keeps it while the pointer passes over the list.
 */
function keepFocusInSearch(event: PointerEvent<HTMLDivElement>): void {
    event.preventDefault();
}

/**
 * A picker for choosing Categories from a Project's Categories. It lists only the Categories it is given, filtered by what is typed, and
 * stays open while they are ticked and unticked, so several can be changed in a row. Given `onCreate`, a typed name that matches no
 * Category, ignoring case, is offered as Create "x". The chosen Categories follow the given Categories' order.
 */
export function CategoryPicker({
    id,
    categories,
    value,
    isCreating = false,
    onChange,
    onCreate,
}: {
    id: string;
    categories: Category[];
    value: Category[];
    isCreating?: boolean;
    onChange: (categories: Category[]) => void;
    onCreate?: (name: string, onCreated: () => void) => void;
}) {
    const [query, setQuery] = useState('');

    const categoryIds = new Set(value.map((category) => category.id));
    const name = query.trim();
    const lowercaseName = name.toLowerCase();
    const matchingCategories = categories.filter((category) =>
        category.name.toLowerCase().includes(lowercaseName),
    );
    const canCreateCategories = onCreate !== undefined;
    const canCreate =
        canCreateCategories &&
        name !== '' &&
        !categories.some(
            (category) => category.name.toLowerCase() === lowercaseName,
        );

    const searchLabel = canCreateCategories
        ? 'Find or create a category'
        : 'Find a category';

    const changeCategory = (category: Category, isApplied: boolean): void => {
        onChange(
            categories.filter((candidate) =>
                candidate.id === category.id
                    ? isApplied
                    : categoryIds.has(candidate.id),
            ),
        );
    };

    const create = (): void => {
        if (canCreate && !isCreating) {
            onCreate?.(name, () => setQuery(''));
        }
    };

    // The search box keeps its keys from the menu, which would otherwise treat typing as a jump to an item. Enter creates the typed
    // Category, or toggles the first match; the down arrow moves into the list.
    const handleSearchKeyDown = (
        event: KeyboardEvent<HTMLInputElement>,
    ): void => {
        if (event.key === 'Escape') {
            return;
        }

        event.stopPropagation();

        if (event.key === 'Enter') {
            event.preventDefault();

            if (canCreate) {
                create();
            } else if (matchingCategories.length > 0) {
                const [firstMatch] = matchingCategories;
                changeCategory(firstMatch, !categoryIds.has(firstMatch.id));
            }
        }

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            event.currentTarget
                .closest('[role="menu"]')
                ?.querySelector<HTMLElement>('[role^="menuitem"]')
                ?.focus();
        }
    };

    return (
        <DropdownMenu
            onOpenChange={(open) => {
                if (!open) {
                    setQuery('');
                }
            }}
        >
            <DropdownMenuTrigger asChild>
                <Button
                    id={id}
                    variant="ghost"
                    size="sm"
                    className="-ml-2.5 h-auto min-h-8 max-w-full justify-start py-1 font-normal"
                >
                    {value.length === 0 ? (
                        <span className="text-muted-foreground">None</span>
                    ) : (
                        <CategoryChips categories={value} />
                    )}
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent align="start" className="w-64">
                {/* Focused as the menu opens, which keeps the menu from focusing itself instead. */}
                <Input
                    autoFocus
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                    onKeyDown={handleSearchKeyDown}
                    maxLength={50}
                    placeholder={searchLabel}
                    aria-label={searchLabel}
                    autoComplete="off"
                    className="mb-1 h-8"
                />

                {matchingCategories.map((category) => (
                    <DropdownMenuCheckboxItem
                        key={category.id}
                        checked={categoryIds.has(category.id)}
                        onCheckedChange={(checked) =>
                            changeCategory(category, checked)
                        }
                        onSelect={(event) => event.preventDefault()}
                        onPointerMove={keepFocusInSearch}
                        onPointerLeave={keepFocusInSearch}
                        className="hover:bg-accent hover:text-accent-foreground"
                    >
                        <CategorySwatch color={category.color} />
                        <span className="truncate">{category.name}</span>
                    </DropdownMenuCheckboxItem>
                ))}

                {canCreate && (
                    <DropdownMenuItem
                        disabled={isCreating}
                        onSelect={(event) => {
                            event.preventDefault();
                            create();
                        }}
                        onPointerMove={keepFocusInSearch}
                        onPointerLeave={keepFocusInSearch}
                        className="hover:bg-accent hover:text-accent-foreground"
                    >
                        <Plus />
                        <span className="truncate">Create “{name}”</span>
                    </DropdownMenuItem>
                )}

                {categories.length === 0 && name === '' && (
                    <p className="px-2 py-1.5 text-sm text-muted-foreground">
                        {canCreateCategories
                            ? 'No categories yet. Type a name to create one.'
                            : 'No categories yet.'}
                    </p>
                )}

                {matchingCategories.length === 0 &&
                    !canCreate &&
                    name !== '' && (
                        <p className="px-2 py-1.5 text-sm text-muted-foreground">
                            No matching categories.
                        </p>
                    )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * The detail dialog's Categories. Each change saves at once, and shows on the dialog and the Task's card before the server answers. A
 * Category created here is given the palette's next colour by the server and applied to the Task.
 */
export function TaskCategories({
    id,
    project,
    categories,
    task,
}: {
    id: string;
    project: ProjectSummary;
    categories: Category[];
    task: TaskDetail;
}) {
    const [isCreating, setIsCreating] = useState(false);

    const saveCategories = (chosenCategories: Category[]): void => {
        const reportFailedChange = (): false => {
            toast.error(
                'The categories could not be changed. Please try again.',
            );

            return false;
        };

        router
            .optimistic<{ task: TaskDetail; tasks: TasksByStatus }>(
                (props) => ({
                    task: { ...props.task, categories: chosenCategories },
                    tasks: changeTask(props.tasks, task.id, {
                        categories: chosenCategories,
                    }),
                }),
            )
            .patch(
                TaskController.update.url({ project, task }),
                {
                    category_ids: chosenCategories.map(
                        (category) => category.id,
                    ),
                },
                {
                    only: ['task', 'tasks'],
                    preserveScroll: true,
                    preserveState: true,
                    onError: reportFailedChange,
                    onHttpException: reportFailedChange,
                    onNetworkError: reportFailedChange,
                },
            );
    };

    const createCategory = (name: string, onCreated: () => void): void => {
        const reportFailedCreation = (message?: string): false => {
            toast.error(
                message ??
                    'The category could not be created. Please try again.',
            );

            return false;
        };

        router.post(
            TaskCategoryController.store.url({ project, task }),
            { name },
            {
                only: ['task', 'tasks', 'categories'],
                preserveScroll: true,
                preserveState: true,
                onStart: () => setIsCreating(true),
                onFinish: () => setIsCreating(false),
                onSuccess: onCreated,
                onError: (errors) => reportFailedCreation(errors.name),
                onHttpException: () => reportFailedCreation(),
                onNetworkError: () => reportFailedCreation(),
            },
        );
    };

    return (
        <CategoryPicker
            id={id}
            categories={categories}
            value={task.categories}
            isCreating={isCreating}
            onChange={saveCategories}
            onCreate={createCategory}
        />
    );
}
