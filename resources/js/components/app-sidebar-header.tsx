import { Link } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type {
    BreadcrumbItem as BreadcrumbItemType,
    HeaderAction,
    HeaderLink,
} from '@/types';

export function AppSidebarHeader({
    title,
    breadcrumbs = [],
    headerLinks = [],
    headerActions = [],
}: {
    title?: string;
    breadcrumbs?: BreadcrumbItemType[];
    headerLinks?: HeaderLink[];
    headerActions?: HeaderAction[];
}) {
    return (
        <header className="flex shrink-0 items-center gap-2 px-5 pt-6 pb-5 sm:px-8">
            <SidebarTrigger className="-ml-2 size-8 shrink-0 text-muted-foreground" />

            <div className="min-w-0 flex-1">
                {title === undefined ? (
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                ) : (
                    <h1 className="text-[22px] leading-[1.3] font-semibold tracking-[-0.02em] wrap-anywhere">
                        {title}
                    </h1>
                )}
            </div>

            {(headerLinks.length > 0 || headerActions.length > 0) && (
                <div className="flex shrink-0 items-center gap-2">
                    {headerLinks.map((headerLink) => (
                        <Button
                            key={headerLink.title}
                            variant="ghost"
                            className="gap-1.5"
                            asChild
                        >
                            <Link href={headerLink.href} prefetch>
                                <headerLink.icon />
                                <span className="sr-only sm:not-sr-only">
                                    {headerLink.title}
                                </span>
                            </Link>
                        </Button>
                    ))}

                    {headerActions.map((headerAction) => (
                        <HeaderActionButton
                            key={headerAction.title}
                            {...headerAction}
                        />
                    ))}
                </div>
            )}
        </header>
    );
}

function HeaderActionButton({
    title,
    icon: Icon,
    shortcut,
    onClick,
}: HeaderAction) {
    const button = (
        <Button
            onClick={onClick}
            aria-keyshortcuts={shortcut}
            className="gap-1.5 sm:has-[>svg]:pr-3 sm:has-[>svg]:pl-2.25"
        >
            <Icon />
            <span className="sr-only sm:not-sr-only">{title}</span>
        </Button>
    );

    if (shortcut === undefined) {
        return button;
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>{button}</TooltipTrigger>
            <TooltipContent>Shortcut: {shortcut}</TooltipContent>
        </Tooltip>
    );
}
