import { router, useForm } from '@inertiajs/react';
import { Check, Copy } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import InvitationController from '@/actions/App/Http/Controllers/InvitationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';
import type {
    PendingInvitation,
    ProjectMemberListing,
    ProjectSummary,
} from '@/types';

type ProjectMembersProps = {
    project: ProjectSummary;
    members: ProjectMemberListing[];
    invitations: PendingInvitation[];
    canManageMembers: boolean;
};

export default function ProjectMembers({
    project,
    members,
    invitations,
    canManageMembers,
}: ProjectMembersProps) {
    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Members"
                description={
                    canManageMembers
                        ? 'Invite people by email. Invitations expire after 7 days.'
                        : 'The people who work on this project'
                }
            />

            {canManageMembers && (
                <InviteForm project={project} invitations={invitations} />
            )}

            <ul className="divide-y rounded-lg border">
                {members.map((member) => (
                    <li
                        key={member.id}
                        className="flex items-center justify-between gap-4 px-4 py-3 text-sm"
                    >
                        <div className="min-w-0">
                            <p className="truncate font-medium">
                                {member.name}
                            </p>
                            <p className="truncate text-muted-foreground">
                                {member.email}
                            </p>
                        </div>

                        {member.is_owner && (
                            <Badge variant="secondary">Owner</Badge>
                        )}
                    </li>
                ))}
            </ul>

            {invitations.length > 0 && (
                <div className="space-y-3">
                    <h4 className="text-sm font-medium">Pending invitations</h4>

                    <ul className="divide-y rounded-lg border">
                        {invitations.map((invitation) => (
                            <InvitationRow
                                key={invitation.id}
                                project={project}
                                invitation={invitation}
                                canManageMembers={canManageMembers}
                            />
                        ))}
                    </ul>
                </div>
            )}
        </div>
    );
}

function InviteForm({
    project,
    invitations,
}: {
    project: ProjectSummary;
    invitations: PendingInvitation[];
}) {
    const form = useForm({ email: '' });
    const [invitedEmail, setInvitedEmail] = useState<string | null>(null);

    const invited = invitations.find(
        (invitation) => invitation.email === invitedEmail,
    );

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.post(InvitationController.store.url(project), {
            preserveScroll: true,
            onSuccess: () => {
                setInvitedEmail(form.data.email.trim().toLowerCase());
                form.reset();
            },
        });
    };

    return (
        <div className="space-y-4">
            <form onSubmit={submit} className="grid gap-2">
                <Label htmlFor="invite-email">Email address</Label>

                <div className="flex gap-2">
                    <Input
                        id="invite-email"
                        type="email"
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                        required
                        autoComplete="off"
                        placeholder="email@example.com"
                    />

                    <Button
                        type="submit"
                        disabled={form.processing || form.data.email === ''}
                        data-test="invite-member-button"
                    >
                        Invite
                    </Button>
                </div>

                <InputError message={form.errors.email} />
            </form>

            {invited?.url && (
                <div className="space-y-2 rounded-lg border bg-muted/40 p-4 text-sm">
                    <p>
                        We emailed an invitation to{' '}
                        <span className="font-medium">{invited.email}</span>.
                        You can also share this link with them:
                    </p>

                    <div className="flex gap-2">
                        <Input
                            readOnly
                            value={invited.url}
                            onFocus={(event) => event.target.select()}
                            aria-label="Invitation link"
                            className="font-mono text-xs"
                        />
                        <CopyLinkButton url={invited.url} />
                    </div>
                </div>
            )}
        </div>
    );
}

function InvitationRow({
    project,
    invitation,
    canManageMembers,
}: {
    project: ProjectSummary;
    invitation: PendingInvitation;
    canManageMembers: boolean;
}) {
    const [processing, setProcessing] = useState(false);

    const visitOptions = {
        preserveScroll: true,
        onStart: () => setProcessing(true),
        onFinish: () => setProcessing(false),
    };

    return (
        <li className="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 text-sm">
            <div className="min-w-0">
                <p className="truncate font-medium">{invitation.email}</p>
                <p
                    className={
                        invitation.is_expired
                            ? 'text-red-600 dark:text-red-400'
                            : 'text-muted-foreground'
                    }
                >
                    {invitation.is_expired ? 'Expired' : 'Expires'}{' '}
                    <time dateTime={invitation.expires_at}>
                        {invitation.expires_on}
                    </time>
                </p>
            </div>

            {canManageMembers && (
                <div className="flex gap-2">
                    {invitation.url && !invitation.is_expired && (
                        <CopyLinkButton url={invitation.url} />
                    )}

                    <Button
                        variant="secondary"
                        size="sm"
                        disabled={processing}
                        onClick={() =>
                            router.post(
                                InvitationController.resend.url([
                                    project,
                                    invitation,
                                ]),
                                {},
                                visitOptions,
                            )
                        }
                        data-test="resend-invitation-button"
                    >
                        Resend
                    </Button>

                    <Button
                        variant="ghost"
                        size="sm"
                        disabled={processing}
                        onClick={() =>
                            router.delete(
                                InvitationController.destroy.url([
                                    project,
                                    invitation,
                                ]),
                                visitOptions,
                            )
                        }
                        data-test="revoke-invitation-button"
                    >
                        Revoke
                    </Button>
                </div>
            )}
        </li>
    );
}

function CopyLinkButton({ url }: { url: string }) {
    const [copiedText, copy] = useClipboard();
    const isCopied = copiedText === url;
    const Icon = isCopied ? Check : Copy;

    return (
        <Button
            type="button"
            variant="outline"
            size="sm"
            onClick={() => void copy(url)}
            data-test="copy-invitation-link-button"
        >
            <Icon />
            {isCopied ? 'Copied' : 'Copy link'}
        </Button>
    );
}
