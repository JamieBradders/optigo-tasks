import { router } from '@inertiajs/react';
import { useRef, useState } from 'react';
import ProjectMembershipController from '@/actions/App/Http/Controllers/ProjectMembershipController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import ProjectMembers from '@/components/project-members';
import { DestructiveRow } from '@/components/settings-parts';
import { ProjectSettingsTabs } from '@/components/project-settings-tabs';
import type {
    PendingInvitation,
    ProjectMemberListing,
    ProjectSettingsCounts,
    ProjectSummary,
} from '@/types';

type ProjectMembersPageProps = {
    project: ProjectSummary;
    counts: ProjectSettingsCounts;
    members: ProjectMemberListing[];
    invitations: PendingInvitation[];
    emailIsOn: boolean;
    can: { manageMembers: boolean; leave: boolean };
};

export default function ProjectMembersPage({
    project,
    counts,
    members,
    invitations,
    emailIsOn,
    can,
}: ProjectMembersPageProps) {
    return (
        <ProjectSettingsTabs
            project={project}
            counts={counts}
            current="Members"
        >
            <ProjectMembers
                project={project}
                members={members}
                invitations={invitations}
                canManageMembers={can.manageMembers}
                emailIsOn={emailIsOn}
            />

            {can.leave ? (
                <LeaveProject project={project} />
            ) : (
                <p className="mt-4 text-[13px] text-muted-foreground">
                    Want to leave? Make someone else the owner first.
                </p>
            )}
        </ProjectSettingsTabs>
    );
}

function LeaveProject({ project }: { project: ProjectSummary }) {
    const buttonRef = useRef<HTMLButtonElement>(null);
    const [isConfirming, setIsConfirming] = useState(false);
    const [isLeaving, setIsLeaving] = useState(false);

    const leave = (): void => {
        router.delete(ProjectMembershipController.destroy.url(project), {
            onStart: () => setIsLeaving(true),
            onFinish: () => setIsLeaving(false),
        });
    };

    return (
        <>
            <DestructiveRow
                title="Leave project"
                description="You stop being a member and are unassigned from its tasks."
                buttonRef={buttonRef}
                onClick={() => setIsConfirming(true)}
            />

            <ConfirmDialog
                open={isConfirming}
                returnFocusTo={buttonRef}
                onOpenChange={setIsConfirming}
                title={`Leave ${project.name}?`}
                description="You lose access to the project and are unassigned from its tasks. Your comments, and the tasks you created, keep your name. To come back, ask the owner to invite you again."
                action="Leave project"
                onConfirm={leave}
                disabled={isLeaving}
            />
        </>
    );
}
