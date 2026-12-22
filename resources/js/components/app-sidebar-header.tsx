import { Link } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType, HeaderLink } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
    headerLinks = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
    headerLinks?: HeaderLink[];
}) {
    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>

            {headerLinks.length > 0 && (
                <div className="ml-auto flex items-center gap-2">
                    {headerLinks.map((headerLink) => (
                        <Button
                            key={headerLink.title}
                            variant="outline"
                            size="sm"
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
                </div>
            )}
        </header>
    );
}
