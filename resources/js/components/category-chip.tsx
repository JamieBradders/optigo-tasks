import { cn } from '@/lib/utils';
import type { Category, CategoryColor } from '@/types';

/** Each palette colour's classes: its chip, a tinted background with readable text in light and dark mode, and its solid swatch. */
const COLOR_CLASSES: Record<CategoryColor, { chip: string; swatch: string }> = {
    red: {
        chip: 'bg-red-100 text-red-800 dark:bg-red-500/20 dark:text-red-200',
        swatch: 'bg-red-500',
    },
    orange: {
        chip: 'bg-orange-100 text-orange-800 dark:bg-orange-500/20 dark:text-orange-200',
        swatch: 'bg-orange-500',
    },
    amber: {
        chip: 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200',
        swatch: 'bg-amber-500',
    },
    green: {
        chip: 'bg-green-100 text-green-800 dark:bg-green-500/20 dark:text-green-200',
        swatch: 'bg-green-500',
    },
    teal: {
        chip: 'bg-teal-100 text-teal-800 dark:bg-teal-500/20 dark:text-teal-200',
        swatch: 'bg-teal-500',
    },
    sky: {
        chip: 'bg-sky-100 text-sky-800 dark:bg-sky-500/20 dark:text-sky-200',
        swatch: 'bg-sky-500',
    },
    blue: {
        chip: 'bg-blue-100 text-blue-800 dark:bg-blue-500/20 dark:text-blue-200',
        swatch: 'bg-blue-500',
    },
    violet: {
        chip: 'bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-200',
        swatch: 'bg-violet-500',
    },
    pink: {
        chip: 'bg-pink-100 text-pink-800 dark:bg-pink-500/20 dark:text-pink-200',
        swatch: 'bg-pink-500',
    },
    gray: {
        chip: 'bg-gray-100 text-gray-800 dark:bg-gray-500/20 dark:text-gray-200',
        swatch: 'bg-gray-500',
    },
};

/**
 * A palette colour as a small solid circle, for the Category picker and for choosing a Category's colour.
 */
export function CategorySwatch({
    color,
    className,
}: {
    color: CategoryColor;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-block size-3 shrink-0 rounded-full',
                COLOR_CLASSES[color].swatch,
                className,
            )}
            aria-hidden
        />
    );
}

/**
 * A Category as a chip in its colour.
 */
export function CategoryChip({
    category,
    className,
}: {
    category: Category;
    className?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex max-w-full items-center rounded-md px-1.5 py-0.5 text-xs font-medium',
                COLOR_CLASSES[category.color].chip,
                className,
            )}
        >
            <span className="truncate">{category.name}</span>
        </span>
    );
}

/**
 * A Task's Categories as a wrapping row of chips.
 */
export function CategoryChips({
    categories,
    className,
}: {
    categories: Category[];
    className?: string;
}) {
    return (
        <span className={cn('flex flex-wrap gap-1', className)}>
            {categories.map((category) => (
                <CategoryChip key={category.id} category={category} />
            ))}
        </span>
    );
}
