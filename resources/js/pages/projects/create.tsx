import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import ProjectController from '@/actions/App/Http/Controllers/ProjectController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { normalizeProjectKeyInput, suggestProjectKey } from '@/lib/project-key';
import { create } from '@/routes/projects';

export default function CreateProject({
    isFirstProject,
}: {
    isFirstProject: boolean;
}) {
    const [name, setName] = useState('');
    const [key, setKey] = useState('');
    const [hasEditedKey, setHasEditedKey] = useState(false);

    const updateName = (value: string): void => {
        setName(value);

        if (!hasEditedKey) {
            setKey(suggestProjectKey(value));
        }
    };

    const updateKey = (value: string): void => {
        setHasEditedKey(true);
        setKey(normalizeProjectKeyInput(value));
    };

    return (
        <>
            <Head
                title={
                    isFirstProject ? 'Create your first project' : 'New project'
                }
            />

            <div className="mx-auto w-full max-w-lg px-4 py-12">
                <Heading
                    title={
                        isFirstProject
                            ? 'Create your first project'
                            : 'New project'
                    }
                    description={
                        isFirstProject
                            ? 'Projects hold your tasks and the people working on them. Start with one, and add more whenever you need.'
                            : 'Give the project a name and a short key. The key prefixes every task, like OPT-42.'
                    }
                />

                <Form {...ProjectController.store.form()} className="space-y-6">
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>

                                <Input
                                    id="name"
                                    name="name"
                                    value={name}
                                    onChange={(event) =>
                                        updateName(event.target.value)
                                    }
                                    required
                                    autoFocus
                                    autoComplete="off"
                                    placeholder="e.g. Marketing site"
                                />

                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="key">Key</Label>

                                <Input
                                    id="key"
                                    name="key"
                                    value={key}
                                    onChange={(event) =>
                                        updateKey(event.target.value)
                                    }
                                    required
                                    maxLength={5}
                                    autoComplete="off"
                                    className="w-32 font-mono uppercase"
                                    placeholder="OPT"
                                />

                                <p className="text-sm text-muted-foreground">
                                    2 to 5 letters or numbers, starting with a
                                    letter.
                                    {key && (
                                        <>
                                            {' '}
                                            Tasks will look like{' '}
                                            <span className="font-mono text-foreground">
                                                {key}-1
                                            </span>
                                            .
                                        </>
                                    )}
                                </p>

                                <InputError message={errors.key} />
                            </div>

                            <Button type="submit" disabled={processing}>
                                Create project
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CreateProject.layout = {
    breadcrumbs: [
        {
            title: 'New project',
            href: create(),
        },
    ],
};
