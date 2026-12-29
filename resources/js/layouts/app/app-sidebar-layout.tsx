import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { cn } from '@/lib/utils';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    title,
    breadcrumbs = [],
    headerLinks = [],
    headerActions = [],
    fitsWindow = false,
}: AppLayoutProps) {
    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent
                variant="sidebar"
                className={cn(
                    'min-w-0 overflow-x-clip',
                    fitsWindow && 'md:h-svh',
                )}
            >
                <AppSidebarHeader
                    title={title}
                    breadcrumbs={breadcrumbs}
                    headerLinks={headerLinks}
                    headerActions={headerActions}
                />
                {children}
            </AppContent>
        </AppShell>
    );
}
