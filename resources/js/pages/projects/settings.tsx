import { Form, Head, setLayoutProps, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import ProjectMembershipController from '@/actions/App/Http/Controllers/ProjectMembershipController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import ProjectCategories from '@/components/project-categories';
import ProjectMembers from '@/components/project-members';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { normalizeProjectKeyInput } from '@/lib/project-key';
import { edit, show } from '@/routes/projects';
import type {
    Category,
    CategoryColor,
    CategoryColorOption,
    PendingInvitation,
    ProjectMemberListing,
    ProjectSummary,
} from '@/types';

type ProjectSettingsProps = {
    project: ProjectSummary;
    owner: { id: number; name: string };
    members: ProjectMemberListing[];
    invitations: PendingInvitation[];
    categories: Category[];
    categoryColors: CategoryColorOption[];
    nextCategoryColor: CategoryColor;
    can: {
        update: boolean;
        delete: boolean;
        manageMembers: boolean;
        leave: boolean;
    };
};

export default function ProjectSettings({
    project,
    owner,
    members,
    invitations,
    categories,
    categoryColors,
    nextCategoryColor,
    can,
}: ProjectSettingsProps) {
    setLayoutProps({
        breadcrumbs: [
            { title: project.name, href: show(project) },
            { title: 'Settings', href: edit(project) },
        ],
    });

    return (
        <>
            <Head title={`${project.name} settings`} />

            <div className="px-5 pt-3 pb-6 sm:px-8">
                <Heading
                    title="Project settings"
                    description={`Manage ${project.name}`}
                />

                <section className="max-w-xl space-y-12">
                    {can.update ? (
                        <GeneralSettingsForm project={project} />
                    ) : (
                        <GeneralSettingsSummary
                            project={project}
                            owner={owner}
                        />
                    )}

                    <ProjectMembers
                        project={project}
                        members={members}
                        invitations={invitations}
                        canManageMembers={can.manageMembers}
                    />

                    <ProjectCategories
                        project={project}
                        categories={categories}
                        colors={categoryColors}
                        nextColor={nextCategoryColor}
                    />

                    {can.leave && <LeaveProject project={project} />}

                    {can.delete && <DeleteProject project={project} />}
                </section>
            </div>
        </>
    );
}

function GeneralSettingsForm({ project }: { project: ProjectSummary }) {
    const form = useForm({ name: project.name, key: project.key });
    const [isConfirmingKeyChange, setIsConfirmingKeyChange] = useState(false);

    const isChangingKey = form.data.key !== project.key;

    const save = (): void => {
        form.patch(ProjectController.update.url(project), {
            preserveScroll: true,
            onSuccess: () => form.setDefaults(),
            onFinish: () => setIsConfirmingKeyChange(false),
        });
    };

    const submit = (event: FormEvent<HTMLFormElement>): void => {
        event.preventDefault();

        if (isChangingKey) {
            setIsConfirmingKeyChange(true);

            return;
        }

        save();
    };

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="General"
                description="The project's name and the key that prefixes its tasks"
            />

            <form onSubmit={submit} className="space-y-6">
                <div className="grid gap-2">
                    <Label htmlFor="name">Name</Label>

                    <Input
                        id="name"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        required
                        autoComplete="off"
                    />

                    <InputError message={form.errors.name} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="key">Key</Label>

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
                        className="w-32 font-mono uppercase"
                    />

                    <p className="text-sm text-muted-foreground">
                        2 to 5 letters or numbers, starting with a letter.
                        Changing it changes every task identifier and breaks
                        existing links.
                    </p>

                    <InputError message={form.errors.key} />
                </div>

                <Button
                    type="submit"
                    disabled={form.processing || !form.isDirty}
                    data-test="update-project-button"
                >
                    Save
                </Button>
            </form>

            <Dialog
                open={isConfirmingKeyChange}
                onOpenChange={setIsConfirmingKeyChange}
            >
                <DialogContent>
                    <DialogTitle>
                        Change the key from {project.key} to {form.data.key}?
                    </DialogTitle>
                    <DialogDescription>
                        Every task identifier changes with it, so{' '}
                        <span className="font-mono text-foreground">
                            {project.key}-12
                        </span>{' '}
                        becomes{' '}
                        <span className="font-mono text-foreground">
                            {form.data.key}-12
                        </span>
                        . Links to this project or its tasks that people have
                        saved or shared will stop working.
                    </DialogDescription>

                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="secondary">Cancel</Button>
                        </DialogClose>

                        <Button
                            onClick={save}
                            disabled={form.processing}
                            data-test="confirm-key-change-button"
                        >
                            Change key
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function GeneralSettingsSummary({
    project,
    owner,
}: {
    project: ProjectSummary;
    owner: ProjectSettingsProps['owner'];
}) {
    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="General"
                description={`Only ${owner.name}, the project owner, can rename the project, change its key or delete it.`}
            />

            <dl className="grid grid-cols-[6rem_1fr] gap-y-3 text-sm">
                <dt className="text-muted-foreground">Name</dt>
                <dd>{project.name}</dd>

                <dt className="text-muted-foreground">Key</dt>
                <dd className="font-mono">{project.key}</dd>

                <dt className="text-muted-foreground">Owner</dt>
                <dd>{owner.name}</dd>
            </dl>
        </div>
    );
}

function LeaveProject({ project }: { project: ProjectSummary }) {
    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Leave project"
                description="Stop being a member of this project"
            />

            <Dialog>
                <DialogTrigger asChild>
                    <Button variant="outline" data-test="leave-project-button">
                        Leave project
                    </Button>
                </DialogTrigger>
                <DialogContent>
                    <DialogTitle>Leave {project.name}?</DialogTitle>
                    <DialogDescription>
                        You lose access to the project and are unassigned from
                        its tasks. Your comments, and the tasks you created,
                        keep your name. To come back, ask the owner to invite
                        you again.
                    </DialogDescription>

                    <Form
                        {...ProjectMembershipController.destroy.form(project)}
                    >
                        {({ processing }) => (
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Cancel
                                    </Button>
                                </DialogClose>

                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                    data-test="confirm-leave-project-button"
                                >
                                    Leave project
                                </Button>
                            </DialogFooter>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

function DeleteProject({ project }: { project: ProjectSummary }) {
    const [confirmation, setConfirmation] = useState('');

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Delete project"
                description="Permanently delete the project and everything in it"
            />

            <div className="space-y-4 rounded-lg border border-red-100 bg-red-50 p-4 dark:border-red-200/10 dark:bg-red-700/10">
                <div className="relative space-y-0.5 text-red-600 dark:text-red-100">
                    <p className="font-medium">Warning</p>
                    <p className="text-sm">
                        All of the project's tasks, comments and categories are
                        deleted with it. This cannot be undone.
                    </p>
                </div>

                <Dialog onOpenChange={() => setConfirmation('')}>
                    <DialogTrigger asChild>
                        <Button
                            variant="destructive"
                            data-test="delete-project-button"
                        >
                            Delete project
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>Delete {project.name}?</DialogTitle>
                        <DialogDescription>
                            The project and everything in it will be permanently
                            deleted for every member. Type{' '}
                            <span className="font-medium text-foreground">
                                {project.name}
                            </span>{' '}
                            to confirm.
                        </DialogDescription>

                        <Form
                            {...ProjectController.destroy.form(project)}
                            className="space-y-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label
                                            htmlFor="confirm-name"
                                            className="sr-only"
                                        >
                                            Project name
                                        </Label>

                                        <Input
                                            id="confirm-name"
                                            name="name"
                                            value={confirmation}
                                            onChange={(event) =>
                                                setConfirmation(
                                                    event.target.value,
                                                )
                                            }
                                            autoComplete="off"
                                            placeholder={project.name}
                                        />

                                        <InputError message={errors.name} />
                                    </div>

                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="secondary"
                                            >
                                                Cancel
                                            </Button>
                                        </DialogClose>

                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={
                                                processing ||
                                                confirmation !== project.name
                                            }
                                            data-test="confirm-delete-project-button"
                                        >
                                            Delete project
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </div>
        </div>
    );
}
