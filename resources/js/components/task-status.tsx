import { router } from '@inertiajs/react';
import { Trigger as UnstyledSelectTrigger } from '@radix-ui/react-select';
import { toast } from 'sonner';
import TaskController from '@/actions/App/Http/Controllers/TaskController';
import { StatusDot, StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem } from '@/components/ui/select';
import { placeTask } from '@/lib/board';
import type {
    ProjectSummary,
    StatusOption,
    TaskDetail,
    TasksByStatus,
} from '@/types';

/**
 * A menu for choosing one of the board's Statuses, opened from the chosen Status's pill.
 */
export function StatusSelect({
    id,
    statuses,
    value,
    onChange,
}: {
    id: string;
    statuses: StatusOption[];
    value: string;
    onChange: (status: string) => void;
}) {
    const chosenStatus = statuses.find((status) => status.value === value);

    return (
        <Select value={value} onValueChange={onChange}>
            <UnstyledSelectTrigger asChild>
                <Button id={id} variant="ghost" className="-ml-2 h-7.5 px-2">
                    {chosenStatus && <StatusPill status={chosenStatus} />}
                </Button>
            </UnstyledSelectTrigger>

            <SelectContent align="start">
                {statuses.map((status) => (
                    <SelectItem key={status.value} value={status.value}>
                        <StatusDot status={status} />
                        {status.label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

/**
 * The detail dialog's Status. A change saves at once, and moves the Task's card to the top of its new column before the server answers.
 */
export function TaskStatusSelect({
    id,
    project,
    statuses,
    task,
}: {
    id: string;
    project: ProjectSummary;
    statuses: StatusOption[];
    task: TaskDetail;
}) {
    const changeStatus = (status: string): void => {
        const reportFailedChange = (): false => {
            toast.error('The status could not be changed. Please try again.');

            return false;
        };

        router
            .optimistic<{ task: TaskDetail; tasks: TasksByStatus }>(
                (props) => ({
                    task: { ...props.task, status },
                    tasks: placeTask(
                        props.tasks,
                        {
                            id: task.id,
                            number: task.number,
                            identifier: task.identifier,
                            title: task.title,
                            assignees: task.assignees,
                            categories: task.categories,
                        },
                        status,
                        0,
                    ),
                }),
            )
            .patch(
                TaskController.update.url({ project, task }),
                { status },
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
        <StatusSelect
            id={id}
            statuses={statuses}
            value={task.status}
            onChange={changeStatus}
        />
    );
}
