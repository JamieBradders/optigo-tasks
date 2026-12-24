import { cn } from '@/lib/utils';

/**
 * The "OptiGo. Tasks" logo, which shortens to "O." while the sidebar is collapsed to icons.
 */
export default function AppLogo({ className }: { className?: string }) {
    return (
        <span
            className={cn(
                'font-logo text-[17px] leading-normal tracking-[-0.02em] whitespace-nowrap',
                className,
            )}
        >
            <span className="sr-only">OptiGo Tasks</span>
            <span
                aria-hidden="true"
                className="group-data-[collapsible=icon]:hidden"
            >
                <strong className="font-bold">OptiGo.</strong>{' '}
                <span className="text-muted-foreground">Tasks</span>
            </span>
            <strong
                aria-hidden="true"
                className="hidden font-bold group-data-[collapsible=icon]:inline"
            >
                O.
            </strong>
        </span>
    );
}
