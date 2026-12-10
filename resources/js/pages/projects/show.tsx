import { Head, setLayoutProps } from '@inertiajs/react';
import { show } from '@/routes/projects';
import type { ProjectSummary, StatusOption } from '@/types';

export default function ShowProject({
    project,
    statuses,
}: {
    project: ProjectSummary;
    statuses: StatusOption[];
}) {
    setLayoutProps({
        breadcrumbs: [
            {
                title: project.name,
                href: show(project),
            },
        ],
    });

    return (
        <>
            <Head title={project.name} />

            <h1 className="sr-only">{project.name} board</h1>

            <div className="flex h-full flex-1 gap-4 overflow-x-auto p-4">
                {statuses.map((status) => (
                    <section
                        key={status.value}
                        aria-label={status.label}
                        className="flex w-72 shrink-0 flex-col rounded-xl bg-muted/50"
                    >
                        <header className="flex items-center gap-2 px-3 py-2.5">
                            <h2 className="text-sm font-medium">
                                {status.label}
                            </h2>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                0
                            </span>
                        </header>

                        <div className="flex flex-1 flex-col gap-2 px-2 pb-2">
                            <p className="rounded-lg border border-dashed px-3 py-6 text-center text-xs text-muted-foreground">
                                No tasks
                            </p>
                        </div>
                    </section>
                ))}
            </div>
        </>
    );
}
