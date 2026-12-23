import { Link, usePage } from '@inertiajs/react';
import { Plus, Settings } from 'lucide-react';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { create, edit, show } from '@/routes/projects';
import type { ProjectSummary } from '@/types';

export function NavProjects() {
    const { projects } = usePage().props;
    const { isCurrentUrl, isCurrentOrParentUrl } = useCurrentUrl();

    const isProjectActive = (project: ProjectSummary): boolean =>
        isCurrentUrl(show(project)) ||
        isCurrentOrParentUrl(`${show.url(project)}/`);

    return (
        <SidebarGroup className="px-2.5 py-0">
            <SidebarGroupLabel className="h-7 text-muted-foreground group-data-[collapsible=icon]:-mt-7">
                Projects
            </SidebarGroupLabel>
            <SidebarGroupAction
                asChild
                title="New project"
                className="top-0 right-2.5 w-7 text-muted-foreground"
            >
                <Link href={create()} prefetch>
                    <Plus />
                    <span className="sr-only">New project</span>
                </Link>
            </SidebarGroupAction>
            <SidebarMenu>
                {projects.map((project) => {
                    const isActive = isProjectActive(project);

                    return (
                        <SidebarMenuItem key={project.id}>
                            <SidebarMenuButton
                                asChild
                                isActive={isActive}
                                tooltip={{ children: project.name }}
                                // The name may use the settings link's space until that link is shown.
                                className="md:pointer-fine:[li:not(:hover,:has(:focus-visible))>&]:pr-2!"
                            >
                                {/* Not prefetched: the server remembers the last board visited, and never hears of a visit to a prefetched one. */}
                                <Link
                                    href={show(project)}
                                    aria-current={isActive ? 'page' : undefined}
                                >
                                    <span
                                        aria-hidden="true"
                                        className="flex size-4 shrink-0 items-center justify-center rounded-sm bg-avatar text-[10px] leading-none font-semibold text-avatar-foreground"
                                    >
                                        {project.key[0]}
                                    </span>
                                    <span className="truncate">
                                        {project.name}
                                    </span>
                                </Link>
                            </SidebarMenuButton>
                            <SidebarMenuAction
                                asChild
                                showOnHover
                                title={`${project.name} settings`}
                                className="text-muted-foreground"
                            >
                                <Link href={edit(project)} prefetch>
                                    <Settings />
                                    <span className="sr-only">
                                        {project.name} settings
                                    </span>
                                </Link>
                            </SidebarMenuAction>
                        </SidebarMenuItem>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
