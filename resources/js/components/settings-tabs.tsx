import { Link } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type SettingsTab = {
    title: string;
    href: ComponentProps<typeof Link>['href'];
    isCurrent: boolean;
    count?: number;
};

/**
 * A settings page: its title and tabs, then the current tab's content. Each tab has its own address.
 */
export function SettingsTabs({
    title,
    tabs,
    children,
}: {
    title: string;
    tabs: SettingsTab[];
    children: ReactNode;
}) {
    return (
        <div className="mx-auto w-full max-w-[824px] px-5 pt-4 pb-16 md:px-8">
            <h1 className="text-[28px] leading-[1.25] font-bold tracking-[-0.025em]">
                {title}
            </h1>

            <nav
                aria-label={title}
                data-slot="settings-tabs"
                className="mt-4.5 flex gap-6 border-b"
            >
                {tabs.map((tab) => (
                    <Link
                        key={tab.title}
                        href={tab.href}
                        aria-current={tab.isCurrent ? 'page' : undefined}
                        className={cn(
                            '-mb-px flex h-10 items-center gap-1.75 border-b-2 text-sm font-medium max-md:h-11',
                            tab.isCurrent
                                ? 'border-foreground'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {tab.title}
                        {tab.count !== undefined && (
                            <span className="text-xs font-normal text-muted-foreground">
                                {tab.count}
                            </span>
                        )}
                    </Link>
                ))}
            </nav>

            {children}
        </div>
    );
}
