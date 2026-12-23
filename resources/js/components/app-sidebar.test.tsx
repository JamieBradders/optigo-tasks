import type { Page } from '@inertiajs/core';
import { App } from '@inertiajs/react';
import { renderToStaticMarkup } from 'react-dom/server';
import { expect, test } from 'vitest';
import { AppSidebar } from '@/components/app-sidebar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

type Link = { href: string; name: string; isCurrent: boolean };

const projects = [
    { id: 1, name: 'Optigo', key: 'OPT' },
    { id: 2, name: 'Garden', key: 'OP' },
];

function SidebarPage() {
    return (
        <TooltipProvider>
            <SidebarProvider>
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>
    );
}

/** The text a screen reader is given, which leaves out anything hidden from it. Hidden elements must hold only text. */
function accessibleText(content: string): string {
    return content
        .replaceAll(/<(\w+)[^>]*aria-hidden="true"[^>]*>.*?<\/\1>/gs, '')
        .replaceAll(/<[^>]*>/g, '')
        .trim();
}

/** Render the sidebar as someone sees it at a URL, and read its links. */
function sidebarLinksAt(url: string): Link[] {
    const page = {
        component: 'page',
        url,
        version: null,
        props: {
            errors: {},
            name: 'Optigo',
            auth: { user: { id: 1, name: 'Jo Bloggs' } },
            projects,
            sidebarOpen: true,
        },
    } as unknown as Page;

    const html = renderToStaticMarkup(
        <App
            initialPage={page}
            initialComponent={SidebarPage}
            resolveComponent={() => SidebarPage}
        />,
    );

    return [...html.matchAll(/<a\b([^>]*)>(.*?)<\/a>/gs)].map(
        ([, attributes, content]) => ({
            href: /href="([^"]*)"/.exec(attributes)?.[1] ?? '',
            name: accessibleText(content),
            isCurrent: attributes.includes('aria-current="page"'),
        }),
    );
}

function currentLinksAt(url: string): string[] {
    return sidebarLinksAt(url)
        .filter(({ isCurrent }) => isCurrent)
        .map(({ href }) => href);
}

test.each([
    ['its board', '/projects/OPT'],
    ['its board, filtered', '/projects/OPT?done=all'],
    ['one of its Tasks', '/projects/OPT/tasks/3'],
    ['its settings', '/projects/OPT/settings'],
])('only the current Project is marked as current on %s', (_, url) => {
    expect(currentLinksAt(url)).toEqual(['/projects/OPT']);
});

test('no Project is marked as current away from Projects', () => {
    expect(currentLinksAt('/settings/profile')).toEqual([]);
});

test('the logo links home and is named "OptiGo Tasks"', () => {
    const logo = sidebarLinksAt('/projects/OPT').find(
        ({ href }) => href === '/',
    );

    expect(logo?.name).toBe('OptiGo Tasks');
});

test('each Project is named in full and links to its settings', () => {
    const links = sidebarLinksAt('/projects/OPT').map(({ href, name }) => [
        href,
        name,
    ]);

    expect(links).toEqual(
        expect.arrayContaining([
            ['/projects/OPT', 'Optigo'],
            ['/projects/OPT/settings', 'Optigo settings'],
            ['/projects/OP', 'Garden'],
            ['/projects/OP/settings', 'Garden settings'],
        ]),
    );
});
