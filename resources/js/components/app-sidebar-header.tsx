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
        <header className="flex shrink-0 items-center gap-2 px-5 pt-2.5 pb-1.5 md:px-8 md:pt-6 md:pb-5">
            <SidebarTrigger className="size-8 shrink-0 text-muted-foreground max-md:order-last max-md:-mr-3 max-md:size-11 max-md:text-foreground md:-ml-2" />

            <div className="min-w-0 flex-1">
                {title === undefined ? (
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                ) : (
                    <h1 className="text-[19px] leading-[1.3] font-semibold tracking-[-0.02em] wrap-anywhere md:text-[22px]">
                        {title}
                    </h1>
                )}
            </div>

            {(headerLinks.length > 0 || headerActions.length > 0) && (
                <div className="flex shrink-0 items-center gap-2 max-md:hidden">
                    {headerLinks.map((headerLink) => (
                        <Button
                            key={headerLink.title}
                            variant="ghost"
                            className="gap-1.5"
                            asChild
                        >
                            <Link href={headerLink.href} prefetch>
                                <headerLink.icon />
                                {headerLink.title}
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
            className="gap-1.5 has-[>svg]:pr-3 has-[>svg]:pl-2.25"
        >
            <Icon />
            {title}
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
