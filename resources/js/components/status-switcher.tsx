import { useEffect, useRef } from 'react';
import { StatusPill } from '@/components/status-pill';
import { cn } from '@/lib/utils';
import type { StatusOption, StatusValue } from '@/types';

/** The id of the chosen pill, which takes focus when a dialog closes and the card that opened it is no longer on screen. */
export const CHOSEN_STATUS_PILL_ID = 'chosen-status-pill';

/**
 * A row of pills for choosing which Status a phone shows, since it has no room for the board's columns side by side. The row scrolls
 * sideways when the pills do not fit, and keeps the chosen one in view.
 */
export function StatusSwitcher({
    statuses,
    value,
    onChange,
    className,
}: {
    statuses: StatusOption[];
    value: StatusValue;
    onChange: (status: StatusValue) => void;
    className?: string;
}) {
    const chosenPill = useRef<HTMLButtonElement>(null);

    useEffect(() => {
        chosenPill.current?.scrollIntoView({
            block: 'nearest',
            inline: 'nearest',
        });
    }, [value]);

    return (
        <div
            role="group"
            aria-label="Status"
            className={cn(
                // The space above and below stops the row clipping a pill's focus ring.
                '-my-1 flex scroll-px-4 [scrollbar-width:none] justify-between gap-1 overflow-x-auto px-4 py-1',
                className,
            )}
        >
            {statuses.map((status) => {
                const isChosen = status.value === value;

                return (
                    <button
                        key={status.value}
                        ref={isChosen ? chosenPill : undefined}
                        id={isChosen ? CHOSEN_STATUS_PILL_ID : undefined}
                        type="button"
                        data-value={status.value}
                        aria-pressed={isChosen}
                        onClick={() => onChange(status.value)}
                        // The button is taller than the pill it draws, so that it is easy to tap.
                        className="flex h-11 shrink-0 items-center rounded-full"
                    >
                        <StatusPill
                            status={status}
                            className={cn(
                                'h-6.5 px-2.25',
                                !isChosen &&
                                    'bg-transparent text-muted-foreground',
                            )}
                        />
                    </button>
                );
            })}
        </div>
    );
}
