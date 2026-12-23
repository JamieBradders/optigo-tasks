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
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>Projects</SidebarGroupLabel>
            <SidebarGroupAction asChild title="New project">
                <Link href={create()} prefetch>
                    <Plus />
                    <span className="sr-only">New project</span>
                </Link>
            </SidebarGroupAction>
            <SidebarMenu>
                {projects.map((project) => (
                    <SidebarMenuItem key={project.id}>
                        <SidebarMenuButton
                            asChild
                            isActive={isProjectActive(project)}
                            tooltip={{ children: project.name }}
                        >
                            {/* Not prefetched: the server remembers the last board visited, and never hears of a visit to a prefetched one. */}
                            <Link href={show(project)}>
                                <span className="flex size-4 shrink-0 items-center justify-center rounded-sm bg-sidebar-accent text-[9px] font-semibold text-sidebar-accent-foreground">
                                    {project.key[0]}
                                </span>
                                <span className="truncate">{project.name}</span>
                            </Link>
                        </SidebarMenuButton>
                        <SidebarMenuAction
                            asChild
                            showOnHover
                            title={`${project.name} settings`}
                        >
                            <Link href={edit(project)} prefetch>
                                <Settings />
                                <span className="sr-only">
                                    {project.name} settings
                                </span>
                            </Link>
                        </SidebarMenuAction>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}
