import type { ReactNode } from 'react';
import type {
    BreadcrumbItem,
    HeaderAction,
    HeaderLink,
} from '@/types/navigation';

export type AppLayoutProps = {
    children: ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    headerLinks?: HeaderLink[];
    headerActions?: HeaderAction[];
};

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    message: string;
};

export type AuthLayoutProps = {
    children?: ReactNode;
    name?: string;
    title?: string;
    description?: string;
};
