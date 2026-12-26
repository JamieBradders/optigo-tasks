import { Head, router, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import TestEmailController from '@/actions/App/Http/Controllers/Settings/TestEmailController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import {
    BUTTON_CLASSES,
    FIELD_CLASSES,
    SaveActions,
    SettingRow,
} from '@/components/settings-parts';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';

type PageProps = {
    auth: Auth;
};

export default function Profile({ emailIsOn }: { emailIsOn: boolean }) {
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

            <TestEmail address={auth.user.email} emailIsOn={emailIsOn} />

            <DeleteUser />
        </>
    );
}

function TestEmail({
    address,
    emailIsOn,
}: {
    address: string;
    emailIsOn: boolean;
}) {
    const [isSending, setIsSending] = useState(false);

    const send = (): void => {
        router.post(
            TestEmailController.store.url(),
            {},
            {
                preserveScroll: true,
                onStart: () => setIsSending(true),
                onFinish: () => setIsSending(false),
            },
        );
    };

    return (
        <SettingRow
            label={<h2 className="font-medium">Email delivery</h2>}
            description="Used for invitations and password reset links."
        >
            {emailIsOn ? (
                <div className="flex flex-wrap items-center gap-x-4 gap-y-2">
                    <Button
                        type="button"
                        variant="outline"
                        onClick={send}
                        disabled={isSending}
                        className={BUTTON_CLASSES}
                    >
                        {isSending ? 'Sending…' : 'Send test email'}
                    </Button>
                    <p className="min-w-0 text-[13px] wrap-anywhere text-muted-foreground">
                        Goes to {address}
                    </p>
                </div>
            ) : (
                <div className="space-y-3 text-muted-foreground">
                    <p>
                        Email is off, so invites and password reset links can’t
                        be emailed.
                    </p>
                    <p>
                        <strong className="font-medium text-foreground">
                            To invite someone:
                        </strong>{' '}
                        go to a project’s settings, open Members and create an
                        invite. Then copy its link and send it to them yourself.
                    </p>
                    {/* @todo: add docs link */}
                    <p>
                        <strong className="font-medium text-foreground">
                            To turn email on:
                        </strong>{' '}
                        add your email provider’s details to the app’s settings
                        on the server where it’s installed. If someone else set
                        up OptiGo Tasks, ask them to do this.
                    </p>
                </div>
            )}
        </SettingRow>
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
