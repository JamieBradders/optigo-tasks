import { STATUS_CLASSES } from '@/lib/status';
import { cn } from '@/lib/utils';
import type { StatusOption } from '@/types';

/**
 * A Status as a pill in its colour. It always names the Status beside the dot, because colour alone is not enough to tell them apart.
 */
export function StatusPill({
    status,
    className,
}: {
    status: StatusOption;
    className?: string;
}) {
    const classes = STATUS_CLASSES[status.value];

    return (
        <span
            className={cn(
                'inline-flex h-5.5 items-center gap-1.5 rounded-full pr-2.25 pl-2 text-[13px] leading-none font-medium whitespace-nowrap',
                classes.pill,
                className,
            )}
        >
            <span
                className={cn('size-1.75 shrink-0 rounded-full', classes.dot)}
                aria-hidden
            />
            {status.label}
        </span>
    );
}
