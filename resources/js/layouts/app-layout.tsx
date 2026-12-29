import AppLayoutTemplate from '@/layouts/app/app-sidebar-layout';
import type { AppLayoutProps } from '@/types';

export default function AppLayout({
    title,
    breadcrumbs = [],
    headerLinks = [],
    headerActions = [],
    fitsWindow = false,
    children,
}: AppLayoutProps) {
    return (
        <AppLayoutTemplate
            title={title}
            breadcrumbs={breadcrumbs}
            headerLinks={headerLinks}
            headerActions={headerActions}
            fitsWindow={fitsWindow}
        >
            {children}
        </AppLayoutTemplate>
    );
}
