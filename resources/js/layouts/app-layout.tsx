import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { AppLayoutProps } from '@/types';

export default function AppLayout({
    title,
    breadcrumbs = [],
    headerLinks = [],
    headerActions = [],
    children,
}: AppLayoutProps) {
    return (
        <AppLayoutTemplate
            title={title}
            breadcrumbs={breadcrumbs}
            headerLinks={headerLinks}
            headerActions={headerActions}
        >
            {children}
        </AppLayoutTemplate>
    );
}
