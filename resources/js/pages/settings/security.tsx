import { Form, Head } from '@inertiajs/react';
import { useRef } from 'react';
import SecurityController from '@/actions/App/Http/Controllers/Settings/SecurityController';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import {
    FIELD_CLASSES,
    SaveActions,
    SettingRow,
} from '@/components/settings-parts';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Props as ManagePasskeysProps } from '@/components/manage-passkeys';
import ManagePasskeys from '@/components/manage-passkeys';
import type { Props as ManageTwoFactorProps } from '@/components/manage-two-factor';
import ManageTwoFactor from '@/components/manage-two-factor';

// oxfmt-ignore
type Props = {
    passwordRules: string;
} & ManagePasskeysProps &
    ManageTwoFactorProps;

export default function Security(props: Props) {
    const passwordInput = useRef<HTMLInputElement>(null);
    const currentPasswordInput = useRef<HTMLInputElement>(null);

    return (
        <>
            <Head title="Security settings" />

            <Form
                {...SecurityController.update.form()}
                options={{
                    preserveScroll: true,
                }}
                resetOnError={[
                    'password',
                    'password_confirmation',
                    'current_password',
                ]}
                resetOnSuccess
                onError={(errors) => {
                    if (errors.password) {
                        passwordInput.current?.focus();
                    }

                    if (errors.current_password) {
                        currentPasswordInput.current?.focus();
                    }
                }}
            >
                {({ errors, processing, isDirty, resetAndClearErrors }) => (
                    <>
                        <SettingRow
                            label={<h2 className="font-medium">Password</h2>}
                            description="Use a long, random one that you don’t use anywhere else."
                        >
                            <div className="space-y-4">
                                <div>
                                    <Label htmlFor="current_password">
                                        Current password
                                    </Label>
                                    <div className="mt-2">
                                        <PasswordInput
                                            id="current_password"
                                            ref={currentPasswordInput}
                                            name="current_password"
                                            required
                                            autoComplete="current-password"
                                            aria-invalid={
                                                errors.current_password !==
                                                undefined
                                            }
                                            aria-describedby="current_password-error"
                                            className={FIELD_CLASSES}
                                        />
                                    </div>
                                    <InputError
                                        id="current_password-error"
                                        message={errors.current_password}
                                        className="mt-2"
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="password">
                                        New password
                                    </Label>
                                    <div className="mt-2">
                                        <PasswordInput
                                            id="password"
                                            ref={passwordInput}
                                            name="password"
                                            required
                                            autoComplete="new-password"
                                            passwordrules={props.passwordRules}
                                            aria-invalid={
                                                errors.password !== undefined
                                            }
                                            aria-describedby="password-error"
                                            className={FIELD_CLASSES}
                                        />
                                    </div>
                                    <InputError
                                        id="password-error"
                                        message={errors.password}
                                        className="mt-2"
                                    />
                                </div>
                                <div>
                                    <Label htmlFor="password_confirmation">
                                        Confirm new password
                                    </Label>
                                    <div className="mt-2">
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            required
                                            autoComplete="new-password"
                                            passwordrules={props.passwordRules}
                                            aria-invalid={
                                                errors.password_confirmation !==
                                                undefined
                                            }
                                            aria-describedby="password_confirmation-error"
                                            className={FIELD_CLASSES}
                                        />
                                    </div>
                                    <InputError
                                        id="password_confirmation-error"
                                        message={errors.password_confirmation}
                                        className="mt-2"
                                    />
                                </div>
                            </div>
                        </SettingRow>

                        {isDirty && (
                            <SaveActions
                                processing={processing}
                                onCancel={() => resetAndClearErrors()}
                            />
                        )}
                    </>
                )}
            </Form>

            <ManageTwoFactor
                canManageTwoFactor={props.canManageTwoFactor}
                requiresConfirmation={props.requiresConfirmation}
                twoFactorEnabled={props.twoFactorEnabled}
            />

            <ManagePasskeys
                canManagePasskeys={props.canManagePasskeys}
                passkeys={props.passkeys}
            />
        </>
    );
}

Security.layout = {
    breadcrumbs: [
        {
            title: 'Account settings',
            href: edit(),
        },
    ],
};
