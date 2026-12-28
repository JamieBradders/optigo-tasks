import { Form, Head, Link, setLayoutProps } from '@inertiajs/react';
import InvitationAcceptanceController from '@/actions/App/Http/Controllers/InvitationAcceptanceController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { home, login, logout } from '@/routes';

type InvitationState =
    | 'expired'
    | 'register'
    | 'sign-in'
    | 'accept'
    | 'wrong-account';

type Props = {
    invitation: {
        token: string;
        email: string;
        project: { name: string; key: string };
        expires_at: string;
    };
    state: InvitationState;
    refusal: string | null;
    passwordRules: string;
};

export default function ShowInvitation({
    invitation,
    state,
    refusal,
    passwordRules,
}: Props) {
    setLayoutProps({
        title: `Join ${invitation.project.name}`,
        description:
            state === 'expired'
                ? 'This invitation can no longer be used'
                : `You have been invited to join ${invitation.project.name}`,
    });

    return (
        <>
            <Head title={`Join ${invitation.project.name}`} />

            {state === 'expired' && (
                <div className="space-y-6 text-center text-sm">
                    <p className="text-muted-foreground">
                        This invitation has expired. Ask the project owner to
                        renew it.
                    </p>
                    <TextLink href={home()}>Go to OptiGo Tasks</TextLink>
                </div>
            )}

            {state === 'register' && (
                <RegisterForm
                    invitation={invitation}
                    passwordRules={passwordRules}
                />
            )}

            {state === 'sign-in' && (
                <div className="space-y-6 text-center text-sm">
                    <p className="text-muted-foreground">
                        There is already an account for{' '}
                        <span className="font-medium text-foreground">
                            {invitation.email}
                        </span>
                        . Log in to accept the invitation.
                    </p>
                    <Button asChild className="w-full">
                        <Link href={login()}>Log in</Link>
                    </Button>
                </div>
            )}

            {state === 'accept' && (
                <Form
                    {...InvitationAcceptanceController.accept.form(
                        invitation.token,
                    )}
                    className="space-y-6 text-center text-sm"
                >
                    {({ processing }) => (
                        <>
                            <p className="text-muted-foreground">
                                Accept to become a member of{' '}
                                <span className="font-medium text-foreground">
                                    {invitation.project.name}
                                </span>
                                .
                            </p>
                            <Button
                                type="submit"
                                className="w-full"
                                disabled={processing}
                                data-test="accept-invitation-button"
                            >
                                {processing && <Spinner />}
                                Accept invitation
                            </Button>
                        </>
                    )}
                </Form>
            )}

            {state === 'wrong-account' && (
                <div className="space-y-6 text-center text-sm">
                    <p className="text-muted-foreground" role="alert">
                        {refusal} Log out, then open the link again and sign in
                        as {invitation.email}.
                    </p>
                    <Button asChild variant="secondary" className="w-full">
                        <Link href={logout()} as="button">
                            Log out
                        </Link>
                    </Button>
                </div>
            )}
        </>
    );
}

function RegisterForm({
    invitation,
    passwordRules,
}: {
    invitation: Props['invitation'];
    passwordRules: string;
}) {
    return (
        <Form
            {...InvitationAcceptanceController.register.form(invitation.token)}
            resetOnSuccess={['password', 'password_confirmation']}
            disableWhileProcessing
            className="flex flex-col gap-6"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email address</Label>
                            <Input
                                id="email"
                                type="email"
                                value={invitation.email}
                                readOnly
                                disabled
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input
                                id="name"
                                type="text"
                                required
                                autoFocus
                                autoComplete="name"
                                name="name"
                                placeholder="Full name"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                required
                                autoComplete="new-password"
                                name="password"
                                placeholder="Password"
                                passwordrules={passwordRules}
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                required
                                autoComplete="new-password"
                                name="password_confirmation"
                                placeholder="Confirm password"
                                passwordrules={passwordRules}
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>

                        <Button
                            type="submit"
                            className="mt-2 w-full"
                            data-test="register-through-invitation-button"
                        >
                            {processing && <Spinner />}
                            Create account and join
                        </Button>
                    </div>

                    <div className="text-center text-sm text-muted-foreground">
                        Already have an account?{' '}
                        <TextLink href={login()}>Log in</TextLink>
                    </div>
                </>
            )}
        </Form>
    );
}
