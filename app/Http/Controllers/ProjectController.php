<?php

namespace App\Http\Controllers;

use App\Concerns\ShowsProjectBoard;
use App\Concerns\ShowsProjectSettings;
use App\Http\Requests\DestroyProjectRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    use ShowsProjectBoard, ShowsProjectSettings;

    /**
     * Show the form for creating a Project.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('projects/create', [
            'isFirstProject' => ! $request->user()->projects()->exists(),
        ]);
    }

    /**
     * Create a Project owned by the current user, who also becomes its first Member.
     */
    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = DB::transaction(function () use ($request): Project {
            $project = new Project($request->validated());
            $project->owner()->associate($request->user());
            $project->save();

            $project->members()->attach($request->user());

            return $project;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project created.')]);

        return to_route('projects.show', $project);
    }

    /**
     * Show the Project's board and remember it as the user's last-visited Project.
     */
    public function show(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        return $this->showBoard($request, $project);
    }

    /**
     * Show the General tab of the Project's settings. Every Member can see it; only the Owner can change what is on it.
     */
    public function edit(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        return $this->showSettingsTab('projects/settings', $project, [
            'owner' => $project->owner->only(['id', 'name']),
            'can' => [
                'update' => $request->user()->can('update', $project),
                'delete' => $request->user()->can('delete', $project),
            ],
        ]);
    }

    /**
     * Rename the Project or change its Key.
     */
    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project updated.')]);

        return to_route('projects.edit', $project);
    }

    /**
     * Permanently delete the Project and everything belonging to it, then send the user to where they should land.
     */
    public function destroy(DestroyProjectRequest $request, Project $project): RedirectResponse
    {
        $project->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Project deleted.')]);

        return to_route('home');
    }
}
