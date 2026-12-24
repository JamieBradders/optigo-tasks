import { cn } from '@/lib/utils';
import type { Category, CategoryColor } from '@/types';

/** Each palette colour's classes: its chip, a soft background with dark text of the same hue, and its solid swatch. */
const COLOR_CLASSES: Record<CategoryColor, { chip: string; swatch: string }> = {
    red: {
        chip: 'bg-category-red text-category-red-foreground',
        swatch: 'bg-category-red-dot',
    },
    orange: {
        chip: 'bg-category-orange text-category-orange-foreground',
        swatch: 'bg-category-orange-dot',
    },
    amber: {
        chip: 'bg-category-amber text-category-amber-foreground',
        swatch: 'bg-category-amber-dot',
    },
    green: {
        chip: 'bg-category-green text-category-green-foreground',
        swatch: 'bg-category-green-dot',
    },
    teal: {
        chip: 'bg-category-teal text-category-teal-foreground',
        swatch: 'bg-category-teal-dot',
    },
    sky: {
        chip: 'bg-category-sky text-category-sky-foreground',
        swatch: 'bg-category-sky-dot',
    },
    blue: {
        chip: 'bg-category-blue text-category-blue-foreground',
        swatch: 'bg-category-blue-dot',
    },
    violet: {
        chip: 'bg-category-violet text-category-violet-foreground',
        swatch: 'bg-category-violet-dot',
    },
    pink: {
        chip: 'bg-category-pink text-category-pink-foreground',
        swatch: 'bg-category-pink-dot',
    },
    gray: {
        chip: 'bg-category-gray text-category-gray-foreground',
        swatch: 'bg-category-gray-dot',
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
                'inline-block size-2.5 shrink-0 rounded-full',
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
            data-slot="category-chip"
            className={cn(
                'inline-flex h-5 max-w-full items-center rounded-sm px-1.75 text-xs font-medium',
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
        <span className={cn('flex min-w-0 flex-wrap gap-1', className)}>
            {categories.map((category) => (
                <CategoryChip key={category.id} category={category} />
            ))}
        </span>
    );
}
