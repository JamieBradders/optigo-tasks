import { Head } from '@inertiajs/react';
import AppearanceTabs from '@/components/appearance-tabs';
import { SettingRow } from '@/components/settings-parts';
import { edit } from '@/routes/profile';

export default function Appearance() {
    return (
        <>
            <Head title="Appearance settings" />

            <SettingRow
                label={<h2 className="font-medium">Theme</h2>}
                description="System follows your device’s setting."
            >
                <AppearanceTabs />
            </SettingRow>
        </>
    );
}

Appearance.layout = {
    breadcrumbs: [
        {
            title: 'Account settings',
            href: edit(),
        },
    ],
};
