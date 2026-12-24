import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import {
    FIELD_CLASSES,
    SaveActions,
    SettingRow,
} from '@/components/settings-parts';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

export default function Profile() {
    const { auth } = usePage<PageProps>().props;
    const form = useForm({ name: auth.user.name, email: auth.user.email });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.patch(ProfileController.update.url(), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    };

    const cancel = (): void => {
        form.reset();
        form.clearErrors();
    };

    return (
        <>
            <Head title="Profile settings" />

            <form onSubmit={submit}>
                <SettingRow
                    label={
                        <Label htmlFor="name" className="leading-normal">
                            Name
                        </Label>
                    }
                    description="Shown on your tasks and comments."
                >
                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        required
                        autoComplete="name"
                        aria-invalid={form.errors.name !== undefined}
                        aria-describedby="name-error"
                        className={FIELD_CLASSES}
                    />

                    <InputError
                        id="name-error"
                        message={form.errors.name}
                        className="mt-2"
                    />
                </SettingRow>

                <SettingRow
                    label={
                        <Label htmlFor="email" className="leading-normal">
                            Email address
                        </Label>
                    }
                    description="You use this to log in."
                >
                    <Input
                        id="email"
                        type="email"
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                        required
                        autoComplete="username"
                        aria-invalid={form.errors.email !== undefined}
                        aria-describedby="email-error"
                        className={FIELD_CLASSES}
                    />

                    <InputError
                        id="email-error"
                        message={form.errors.email}
                        className="mt-2"
                    />
                </SettingRow>

                {form.isDirty && (
                    <SaveActions
                        processing={form.processing}
                        onCancel={cancel}
                    />
                )}
            </form>

            <DeleteUser />
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Account settings',
            href: edit(),
        },
    ],
};
