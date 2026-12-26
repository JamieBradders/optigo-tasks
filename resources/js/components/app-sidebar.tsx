import { Link } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { NavProjects } from '@/components/nav-projects';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
} from '@/components/ui/sidebar';
import { home } from '@/routes';

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon">
            <SidebarHeader className="px-2.5 pt-4 pb-0">
                <Link
                    href={home()}
                    className="flex rounded-md px-2 py-0.5 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0"
                >
                    <AppLogo />
                </Link>
            </SidebarHeader>

            <SidebarContent className="py-4.5">
                <NavProjects />
            </SidebarContent>

            <SidebarFooter className="gap-1.5 px-2.5 pt-2 pb-3">
                {/* @todo: once the repo is public, link to it and its README here with NavFooter */}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
