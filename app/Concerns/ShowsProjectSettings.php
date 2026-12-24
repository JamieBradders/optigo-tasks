<?php

namespace App\Concerns;

use App\Models\Project;
use Inertia\Inertia;
use Inertia\Response;

trait ShowsProjectSettings
{
    /**
     * Show one tab of the Project's settings, with what every tab needs: the Project, and the counts beside the tabs' names.
     *
     * @param  array<string, mixed>  $props
     */
    protected function showSettingsTab(string $component, Project $project, array $props): Response
    {
        return Inertia::render($component, [
            'project' => $project->only(['id', 'name', 'key']),
            'counts' => [
                'members' => $project->members()->count(),
                'categories' => $project->categories()->count(),
            ],
            ...$props,
        ]);
    }
}
