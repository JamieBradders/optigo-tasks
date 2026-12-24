import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

/**
 * A link in a page's header bar. Phones have no room for it, so the page must offer another way there.
 */
export type HeaderLink = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon: LucideIcon;
};

/**
 * A button in a page's header bar. Phones have no room for it, so the page must offer it elsewhere. Given a keyboard shortcut, its tooltip
 * names the key that does the same thing. Its onClick must be the same function on every render, because layout props are compared by value and a new
 * function each time re-renders the page without end. The React Compiler drops useCallback here, so hold the function in state.
 */
export type HeaderAction = {
    title: string;
    icon: LucideIcon;
    shortcut?: string;
    onClick: () => void;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
};
