import { router, useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useRef, useState } from 'react';
import InvitationController from '@/actions/App/Http/Controllers/InvitationController';
import ProjectMemberController from '@/actions/App/Http/Controllers/ProjectMemberController';
import ProjectOwnerController from '@/actions/App/Http/Controllers/ProjectOwnerController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import {
    AddPanel,
    BUTTON_CLASSES,
    FIELD_CLASSES,
    ListIntro,
    RowAction,
    RowActions,
    SettingsTable,
} from '@/components/settings-parts';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { UserAvatar } from '@/components/user-avatar';
import { copyInviteLink } from '@/lib/copy-invite-link';
import { cn } from '@/lib/utils';
import type {
    PendingInvitation,
    ProjectMemberListing,
    ProjectSummary,
} from '@/types';

/**
 * The Project's Members and its pending Invitations in one table. Only the Owner can invite people and gets the rows' menus.
 */
export default function ProjectMembers({
    project,
    members,
    invitations,
    canManageMembers,
    emailIsOn,
}: {
    project: ProjectSummary;
    members: ProjectMemberListing[];
    invitations: PendingInvitation[];
    canManageMembers: boolean;
    emailIsOn: boolean;
}) {
    return (
        <>
            <ListIntro
                description="People here can see and work on every task in this project."
                action={canManageMembers ? 'Invite someone' : undefined}
            >
                {(close) => (
                    <InviteForm
                        project={project}
                        emailIsOn={emailIsOn}
                        onClose={close}
                    />
                )}
            </ListIntro>

            <SettingsTable
                columns={['Name', 'Role']}
                hasActions={canManageMembers}
            >
                {members.map((member) => (
                    <tr key={`member-${member.id}`}>
                        <th scope="row">
                            <Person
                                name={member.name}
                                detail={member.email}
                                avatar={
                                    <UserAvatar
                                        name={member.name}
                                        aria-hidden="true"
                                    />
                                }
                            />
                        </th>
                        <td>{member.is_owner ? 'Owner' : 'Member'}</td>
                        {canManageMembers && (
                            <td>
                                {!member.is_owner && (
                                    <MemberActions
                                        project={project}
                                        member={member}
                                    />
                                )}
                            </td>
                        )}
                    </tr>
                ))}

                {invitations.map((invitation) => (
                    <tr key={`invitation-${invitation.id}`}>
                        <th scope="row">
                            <Person
                                name={invitation.email}
                                detail={
                                    <InvitationExpiry invitation={invitation} />
                                }
                                avatar={
                                    <span
                                        aria-hidden="true"
                                        className="flex size-8 shrink-0 items-center justify-center rounded-full border border-dashed border-separator text-xs font-semibold text-avatar-foreground"
                                    >
                                        {invitation.email[0].toUpperCase()}
                                    </span>
                                }
                            />
                        </th>
                        <td>
                            <span className="text-muted-foreground">
                                Invited
                            </span>
                        </td>
                        {canManageMembers && (
                            <td>
                                <InvitationActions
                                    project={project}
                                    invitation={invitation}
                                    emailIsOn={emailIsOn}
                                />
                            </td>
                        )}
                    </tr>
                ))}
            </SettingsTable>
        </>
    );
}

function Person({
    name,
    detail,
    avatar,
}: {
    name: string;
    detail: ReactNode;
    avatar: ReactNode;
}) {
    return (
        <div className="flex items-center gap-3">
            {avatar}
            <div className="min-w-0 wrap-anywhere">
                <p className="font-medium">{name}</p>
                <p className="text-[13px] text-muted-foreground">{detail}</p>
            </div>
        </div>
    );
}

function InvitationExpiry({ invitation }: { invitation: PendingInvitation }) {
    const { is_expired, expires_at, expires_on, expires_in_days } = invitation;

    if (is_expired) {
        return (
            <span className="text-due-late">
                Invite expired on{' '}
                <time dateTime={expires_at}>{expires_on}</time>
            </span>
        );
    }

    return (
        <>
            Invite expires in{' '}
            <time dateTime={expires_at} title={expires_on}>
                {expires_in_days} {expires_in_days === 1 ? 'day' : 'days'}
            </time>
        </>
    );
}

function InviteForm({
    project,
    emailIsOn,
    onClose,
}: {
    project: ProjectSummary;
    emailIsOn: boolean;
    onClose: () => void;
}) {
    const form = useForm({ email: '' });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.post(InvitationController.store.url(project), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <AddPanel
            onSubmit={submit}
            error={
                <InputError
                    id="invite-email-error"
                    message={form.errors.email}
                    className="mt-2"
                />
            }
        >
            <Input
                type="email"
                value={form.data.email}
                onChange={(event) => form.setData('email', event.target.value)}
                required
                autoFocus
                autoComplete="off"
                placeholder="Email address"
                aria-label="Email address"
                aria-invalid={form.errors.email !== undefined}
                aria-describedby="invite-email-error"
                className={cn(
                    FIELD_CLASSES,
                    'w-auto flex-[1_1_220px] max-md:basis-full',
                )}
            />

            <Button
                type="button"
                variant="ghost"
                onClick={onClose}
                className={cn(BUTTON_CLASSES, 'px-2.5')}
            >
                Cancel
            </Button>

            <Button
                type="submit"
                disabled={form.processing}
                className={BUTTON_CLASSES}
            >
                {emailIsOn ? 'Send invite' : 'Create invite'}
            </Button>
        </AddPanel>
    );
}

function MemberActions({
    project,
    member,
}: {
    project: ProjectSummary;
    member: ProjectMemberListing;
}) {
    const triggerRef = useRef<HTMLButtonElement>(null);
    const [confirming, setConfirming] = useState<'transfer' | 'remove' | null>(
        null,
    );
    const transferForm = useForm({ owner_id: member.id });
    const [isRemoving, setIsRemoving] = useState(false);

    const close = (): void => {
        setConfirming(null);
        transferForm.clearErrors();
    };

    const transferOwnership = (): void => {
        transferForm.put(ProjectOwnerController.update.url(project), {
            preserveScroll: true,
            onSuccess: close,
        });
    };

    const remove = (): void => {
        router.delete(ProjectMemberController.destroy.url([project, member]), {
            preserveScroll: true,
            onStart: () => setIsRemoving(true),
            onFinish: () => setIsRemoving(false),
            onSuccess: close,
        });
    };

    return (
        <>
            <RowActions name={member.name} triggerRef={triggerRef}>
                <RowAction onSelect={() => setConfirming('transfer')}>
                    Make owner
                </RowAction>
                <RowAction
                    variant="destructive"
                    onSelect={() => setConfirming('remove')}
                >
                    Remove
                </RowAction>
            </RowActions>

            <ConfirmDialog
                open={confirming === 'transfer'}
                onOpenChange={(open) => !open && close()}
                returnFocusTo={triggerRef}
                title={`Make ${member.name} the owner of ${project.name}?`}
                description="They take over straight away: only they will be able to manage members, change the project’s settings or delete it. You stay a member."
                action="Make owner"
                onConfirm={transferOwnership}
                disabled={transferForm.processing}
            >
                {transferForm.errors.owner_id && (
                    <InputError message={transferForm.errors.owner_id} />
                )}
            </ConfirmDialog>

            <ConfirmDialog
                open={confirming === 'remove'}
                onOpenChange={(open) => !open && close()}
                returnFocusTo={triggerRef}
                title={`Remove ${member.name} from ${project.name}?`}
                description="They lose access to the project and are unassigned from its tasks. Their comments, and the tasks they created, keep their name."
                action="Remove"
                onConfirm={remove}
                disabled={isRemoving}
            />
        </>
    );
}

function InvitationActions({
    project,
    invitation,
    emailIsOn,
}: {
    project: ProjectSummary;
    invitation: PendingInvitation;
    emailIsOn: boolean;
}) {
    const triggerRef = useRef<HTMLButtonElement>(null);
    const [isConfirming, setIsConfirming] = useState(false);
    const [isProcessing, setIsProcessing] = useState(false);
    const { url } = invitation;

    const visitOptions = {
        preserveScroll: true,
        onStart: () => setIsProcessing(true),
        onFinish: () => setIsProcessing(false),
    };

    const resend = (): void => {
        router.post(
            InvitationController.resend.url([project, invitation]),
            {},
            visitOptions,
        );
    };

    const cancel = (): void => {
        router.delete(InvitationController.destroy.url([project, invitation]), {
            ...visitOptions,
            onSuccess: () => setIsConfirming(false),
        });
    };

    return (
        <>
            <RowActions name={invitation.email} triggerRef={triggerRef}>
                <RowAction disabled={isProcessing} onSelect={resend}>
                    {emailIsOn ? 'Resend invite' : 'Renew invite'}
                </RowAction>
                {url && !invitation.is_expired && (
                    <RowAction onSelect={() => void copyInviteLink(url)}>
                        Copy invite link
                    </RowAction>
                )}
                <RowAction
                    variant="destructive"
                    onSelect={() => setIsConfirming(true)}
                >
                    Cancel invite
                </RowAction>
            </RowActions>

            <ConfirmDialog
                open={isConfirming}
                onOpenChange={setIsConfirming}
                returnFocusTo={triggerRef}
                title={`Cancel the invite to ${invitation.email}?`}
                description="The link they were sent stops working. You can invite them again later."
                action="Cancel invite"
                cancelLabel="Keep invite"
                onConfirm={cancel}
                disabled={isProcessing}
            />
        </>
    );
}
