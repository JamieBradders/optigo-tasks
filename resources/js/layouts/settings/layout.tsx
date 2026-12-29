import type { PropsWithChildren } from 'react';
import { SettingsTabs } from '@/components/settings-tabs';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { show as showAbout } from '@/routes/about';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

const TABS = [
    { title: 'Profile', href: edit() },
    { title: 'Security', href: editSecurity() },
    { title: 'Appearance', href: editAppearance() },
    { title: 'About', href: showAbout() },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();

    return (
        <SettingsTabs
            title="Account settings"
            tabs={TABS.map((tab) => ({
                ...tab,
                isCurrent: isCurrentOrParentUrl(tab.href),
            }))}
        >
            {children}
        </SettingsTabs>
    );
}
