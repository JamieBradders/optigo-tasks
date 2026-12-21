import { router } from '@inertiajs/react';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserAvatar } from '@/components/user-avatar';
import { changeTask } from '@/lib/board';
import { cn } from '@/lib/utils';
import type {
    ProjectMember,
    ProjectSummary,
    TaskDetail,
    TasksByStatus,
} from '@/types';

/** The most avatars a card shows side by side, counting the "+N" that stands in for the rest. */
const MAX_CARD_AVATARS = 3;

/**
 * A Task's Assignees as overlapping avatars on its card. When there are more than fit, the last place shows how many more there are.
 * It is hidden from screen readers, because the card's label names the Assignees.
 */
export function AssigneeAvatars({
    assignees,
    className,
}: {
    assignees: ProjectMember[];
    className?: string;
}) {
    const visibleAssignees =
        assignees.length > MAX_CARD_AVATARS
            ? assignees.slice(0, MAX_CARD_AVATARS - 1)
            : assignees;
    const hiddenCount = assignees.length - visibleAssignees.length;

    return (
        <div className={cn('flex -space-x-1.5', className)} aria-hidden>
            {visibleAssignees.map((assignee) => (
                <UserAvatar
                    key={assignee.id}
                    name={assignee.name}
                    className="size-6 text-[10px] ring-2 ring-card"
                />
            ))}

            {hiddenCount > 0 && (
                <span className="flex size-6 items-center justify-center rounded-full bg-muted text-[10px] font-medium text-muted-foreground tabular-nums ring-2 ring-card">
                    +{hiddenCount}
                </span>
            )}
        </div>
    );
}

/**
 * A picker for choosing Assignees from a Project's Members. It lists only the Members it is given, and stays open while they are ticked
 * and unticked, so several can be changed in a row. The chosen Assignees follow the Members' order.
 */
export function AssigneePicker({
    id,
    members,
    value,
    onChange,
}: {
    id: string;
    members: ProjectMember[];
    value: ProjectMember[];
    onChange: (assignees: ProjectMember[]) => void;
}) {
    const assigneeIds = new Set(value.map((assignee) => assignee.id));

    const changeAssignee = (
        member: ProjectMember,
        isAssigned: boolean,
    ): void => {
        onChange(
            members.filter((candidate) =>
                candidate.id === member.id
                    ? isAssigned
                    : assigneeIds.has(candidate.id),
            ),
        );
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    id={id}
                    variant="ghost"
                    size="sm"
                    className="-ml-2.5 h-auto min-h-8 max-w-full justify-start py-1 font-normal"
                >
                    {value.length === 0 ? (
                        <span className="text-muted-foreground">
                            Unassigned
                        </span>
                    ) : (
                        <span className="flex flex-wrap items-center gap-x-3 gap-y-1">
                            {value.map((assignee) => (
                                <span
                                    key={assignee.id}
                                    className="flex items-center gap-1.5"
                                >
                                    <UserAvatar
                                        name={assignee.name}
                                        className="size-5 text-[10px]"
                                        aria-hidden
                                    />
                                    {assignee.name}
                                </span>
                            ))}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>

            <DropdownMenuContent align="start" className="w-56">
                {members.map((member) => (
                    <DropdownMenuCheckboxItem
                        key={member.id}
                        checked={assigneeIds.has(member.id)}
                        onCheckedChange={(checked) =>
                            changeAssignee(member, checked)
                        }
                        onSelect={(event) => event.preventDefault()}
                    >
                        <UserAvatar
                            name={member.name}
                            className="size-5 text-[10px]"
                            aria-hidden
                        />
                        <span className="truncate">{member.name}</span>
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

/**
 * The detail dialog's Assignees. Each change saves at once, and shows on the dialog and the Task's card before the server answers.
 */
export function TaskAssignees({
    id,
    project,
    members,
    task,
}: {
    id: string;
    project: ProjectSummary;
    members: ProjectMember[];
    task: TaskDetail;
}) {
    const saveAssignees = (assignees: ProjectMember[]): void => {
        const reportFailedChange = (): false => {
            toast.error(
                'The assignees could not be changed. Please try again.',
            );

            return false;
        };

        router
            .optimistic<{ task: TaskDetail; tasks: TasksByStatus }>(
                (props) => ({
                    task: { ...props.task, assignees },
                    tasks: changeTask(props.tasks, task.id, { assignees }),
                }),
            )
            .patch(
                TaskController.update.url({ project, task }),
                { assignee_ids: assignees.map((assignee) => assignee.id) },
                {
                    only: ['task', 'tasks'],
                    preserveScroll: true,
                    preserveState: true,
                    onError: reportFailedChange,
                    onHttpException: reportFailedChange,
                    onNetworkError: reportFailedChange,
                },
            );
    };

    return (
        <AssigneePicker
            id={id}
            members={members}
            value={task.assignees}
            onChange={saveAssignees}
        />
    );
}
