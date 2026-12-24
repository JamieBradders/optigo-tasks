import { useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import { DestructiveRow, FIELD_CLASSES } from '@/components/settings-parts';
import { Label } from '@/components/ui/label';

export default function DeleteUser() {
    const buttonRef = useRef<HTMLButtonElement>(null);
    const passwordRef = useRef<HTMLInputElement>(null);
    const [isConfirming, setIsConfirming] = useState(false);
    const form = useForm({ password: '' });
    // The server also refuses with an error about the user's Projects, which isn't a field.
    const errors: { password?: string; projects?: string } = form.errors;

    const setOpen = (open: boolean): void => {
        setIsConfirming(open);
        form.reset();
        form.clearErrors();
    };

    return (
        <>
            <DestructiveRow
                title="Delete account"
                description="Removes your account and the projects only you belong to."
                buttonRef={buttonRef}
                onClick={() => setOpen(true)}
            />

            <ConfirmDialog
                open={isConfirming}
                returnFocusTo={buttonRef}
                onOpenChange={setOpen}
                title="Delete your account?"
                description="Projects where you are the only member are deleted too. In other projects, your tasks and comments stay and show “Deleted user”. You can’t undo this."
                action="Delete account"
                onConfirm={() =>
                    form.delete(ProfileController.destroy.url(), {
                        preserveScroll: true,
                        onError: () => passwordRef.current?.focus(),
                    })
                }
                disabled={form.processing || form.data.password === ''}
            >
                <Label
                    htmlFor="delete-password"
                    className="block leading-normal font-normal"
                >
                    Enter your password to confirm.
                </Label>

                <div className="mt-2">
                    <PasswordInput
                        id="delete-password"
                        ref={passwordRef}
                        value={form.data.password}
                        onChange={(event) =>
                            form.setData('password', event.target.value)
                        }
                        autoComplete="current-password"
                        aria-invalid={errors.password !== undefined}
                        aria-describedby="delete-password-error delete-projects-error"
                        className={FIELD_CLASSES}
                    />
                </div>

                <InputError
                    id="delete-password-error"
                    message={errors.password}
                    className="mt-2"
                />
                <InputError
                    id="delete-projects-error"
                    message={errors.projects}
                    className="mt-2"
                />
            </ConfirmDialog>
        </>
    );
}
