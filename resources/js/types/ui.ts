import type { ReactNode } from 'react';
import type {
    BreadcrumbItem,
    HeaderAction,
    HeaderLink,
} from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    /** The page's main heading, shown in its header in place of the breadcrumbs. */
    title?: string;
    breadcrumbs?: BreadcrumbItem[];
    headerLinks?: HeaderLink[];
    headerActions?: HeaderAction[];
    /** Whether the page is as tall as the window, for a page whose own parts scroll. Phones ignore it, and always scroll the page. */
    fitsWindow?: boolean;
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
    /** The link of an Invitation that was not emailed, for the Owner to copy. */
    inviteLink?: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};
