import { Head, setLayoutProps } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { SettingsTabs } from '@/components/settings-tabs';
import { edit, show } from '@/routes/projects';
import { index as categoriesIndex } from '@/routes/projects/categories';
import { index as membersIndex } from '@/routes/projects/members';
import type { ProjectSettingsCounts, ProjectSummary } from '@/types';

export type ProjectSettingsTab = 'General' | 'Members' | 'Categories';

/**
 * A page of the Project's settings: the title and tabs they all share, then the current tab's content. Each tab has its own address.
 */
export function ProjectSettingsTabs({
    project,
    counts,
    current,
    children,
}: {
    project: ProjectSummary;
    counts: ProjectSettingsCounts;
    current: ProjectSettingsTab;
    children: ReactNode;
}) {
    setLayoutProps({
        breadcrumbs: [
            { title: project.name, href: show(project) },
            { title: 'Settings', href: edit(project) },
        ],
    });

    const tabs: {
        title: ProjectSettingsTab;
        href: ReturnType<typeof edit>;
        count?: number;
    }[] = [
        { title: 'General', href: edit(project) },
        {
            title: 'Members',
            href: membersIndex(project),
            count: counts.members,
        },
        {
            title: 'Categories',
            href: categoriesIndex(project),
            count: counts.categories,
        },
    ];

    return (
        <>
            <Head
                title={
                    current === 'General'
                        ? `${project.name} settings`
                        : `${current} - ${project.name} settings`
                }
            />

            <SettingsTabs
                title="Project settings"
                tabs={tabs.map((tab) => ({
                    ...tab,
                    isCurrent: tab.title === current,
                }))}
            >
                {children}
            </SettingsTabs>
        </>
    );
}
