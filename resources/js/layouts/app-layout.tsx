import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { AppLayoutProps } from '@/types';

export default function AppLayout({
    breadcrumbs = [],
    headerLinks = [],
    headerActions = [],
    children,
}: AppLayoutProps) {
    return (
        <AppLayoutTemplate
            breadcrumbs={breadcrumbs}
            headerLinks={headerLinks}
            headerActions={headerActions}
        >
            {children}
        </AppLayoutTemplate>
    );
}
