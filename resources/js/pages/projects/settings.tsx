import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useRef, useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import { ConfirmDialog } from '@/components/confirm-dialog';
import InputError from '@/components/input-error';
import {
    DestructiveRow,
    FIELD_CLASSES,
    SaveActions,
    SettingRow,
} from '@/components/settings-parts';
import { ProjectSettingsTabs } from '@/components/project-settings-tabs';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { normalizeProjectKeyInput } from '@/lib/project-key';
import { cn } from '@/lib/utils';
import type { ProjectSettingsCounts, ProjectSummary } from '@/types';

type ProjectOwner = { id: number; name: string };

type ProjectSettingsProps = {
    project: ProjectSummary;
    counts: ProjectSettingsCounts;
    owner: ProjectOwner;
    can: { update: boolean; delete: boolean };
};

export default function ProjectSettings({
    project,
    counts,
    owner,
    can,
}: ProjectSettingsProps) {
    return (
        <ProjectSettingsTabs
            project={project}
            counts={counts}
            current="General"
        >
            {can.update ? (
                <GeneralSettingsForm project={project} />
            ) : (
                <GeneralSettingsSummary project={project} owner={owner} />
            )}

            {can.delete && <DeleteProject project={project} />}
        </ProjectSettingsTabs>
    );
}

function GeneralSettingsForm({ project }: { project: ProjectSummary }) {
    const form = useForm({ name: project.name, key: project.key });

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        form.patch(ProjectController.update.url(project), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
        });
    };

    const cancel = (): void => {
        form.reset();
        form.clearErrors();
    };

    return (
        <form onSubmit={submit}>
            <SettingRow
                label={
                    <Label htmlFor="name" className="leading-normal">
                        Name
                    </Label>
                }
                description="Shown in the sidebar and on the board."
            >
                <Input
                    id="name"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    required
                    autoComplete="off"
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
                    <Label htmlFor="key" className="leading-normal">
                        Task key
                    </Label>
                }
                description="Goes in front of every task number."
            >
                <div className="flex flex-wrap items-center gap-x-3.5 gap-y-2">
                    <Input
                        id="key"
                        value={form.data.key}
                        onChange={(event) =>
                            form.setData(
                                'key',
                                normalizeProjectKeyInput(event.target.value),
                            )
                        }
                        required
                        maxLength={5}
                        autoComplete="off"
                        aria-invalid={form.errors.key !== undefined}
                        aria-describedby="key-warning key-error"
                        className={cn(FIELD_CLASSES, 'w-23')}
                    />

                    {form.data.key !== '' && (
                        <span className="text-[13px] text-muted-foreground">
                            Looks like {form.data.key}-12
                        </span>
                    )}
                </div>

                <InputError
                    id="key-error"
                    message={form.errors.key}
                    className="mt-2"
                />

                <div id="key-warning" aria-live="polite">
                    {form.data.key !== project.key && (
                        <p className="mt-2 text-[13px] text-due-soon">
                            This changes every task number in the project, and
                            existing links to tasks will stop working.
                        </p>
                    )}
                </div>
            </SettingRow>

            {form.isDirty && (
                <SaveActions processing={form.processing} onCancel={cancel} />
            )}
        </form>
    );
}

/**
 * What a Member who isn't the Owner sees in place of the form.
 */
function GeneralSettingsSummary({
    project,
    owner,
}: {
    project: ProjectSummary;
    owner: ProjectOwner;
}) {
    return (
        <>
            <p className="pt-6 text-sm text-muted-foreground">
                Only {owner.name}, the project owner, can rename the project,
                change its key or delete it.
            </p>

            <SettingRow label={<p className="font-medium">Name</p>}>
                <p className="wrap-anywhere">{project.name}</p>
            </SettingRow>

            <SettingRow
                label={<p className="font-medium">Task key</p>}
                description="Goes in front of every task number."
            >
                {project.key}
            </SettingRow>

            <SettingRow label={<p className="font-medium">Owner</p>}>
                <p className="wrap-anywhere">{owner.name}</p>
            </SettingRow>
        </>
    );
}

function DeleteProject({ project }: { project: ProjectSummary }) {
    const buttonRef = useRef<HTMLButtonElement>(null);
    const [isConfirming, setIsConfirming] = useState(false);
    const form = useForm({ name: '' });

    const setOpen = (open: boolean): void => {
        setIsConfirming(open);
        form.reset();
        form.clearErrors();
    };

    return (
        <>
            <DestructiveRow
                title="Delete project"
                description="Removes the project with all its tasks, comments and categories."
                buttonRef={buttonRef}
                onClick={() => setOpen(true)}
            />

            <ConfirmDialog
                open={isConfirming}
                returnFocusTo={buttonRef}
                onOpenChange={setOpen}
                title={`Delete ${project.name}?`}
                description="All of its tasks, comments and categories go with it. You can’t undo this."
                action="Delete project"
                onConfirm={() =>
                    form.delete(ProjectController.destroy.url(project))
                }
                disabled={form.processing || form.data.name !== project.name}
            >
                <Label
                    htmlFor="confirm-name"
                    className="block leading-normal font-normal wrap-anywhere"
                >
                    Type <span className="font-medium">{project.name}</span> to
                    confirm.
                </Label>

                <Input
                    id="confirm-name"
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    autoComplete="off"
                    aria-invalid={form.errors.name !== undefined}
                    aria-describedby="confirm-name-error"
                    className={cn(FIELD_CLASSES, 'mt-2')}
                />

                <InputError
                    id="confirm-name-error"
                    message={form.errors.name}
                    className="mt-2"
                />
            </ConfirmDialog>
        </>
    );
}
