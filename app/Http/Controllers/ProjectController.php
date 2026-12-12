<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Http\Requests\DestroyProjectRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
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

        $request->user()->lastVisitedProject()->associate($project)->save();

        return Inertia::render('projects/show', [
            'project' => $project->only(['id', 'name', 'key']),
            'statuses' => Status::options(),
            'tasks' => fn (): array => $this->boardColumns($project),
        ]);
    }

    /**
     * Get the Project's Tasks as board cards, keyed by Status in board order, with each column in its saved order.
     *
     * @return array<string, list<array{id: int, identifier: string, title: string}>>
     */
    private function boardColumns(Project $project): array
    {
        $tasksByStatus = $project->tasks()
            ->orderBy('position')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (Task $task): string => $task->status->value);

        return collect(Status::cases())
            ->mapWithKeys(fn (Status $status): array => [
                $status->value => $tasksByStatus->get($status->value, collect())
                    ->map(fn (Task $task): array => $task->only(['id', 'identifier', 'title']))
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * Show the Project's settings. Every Member can see them; only the Owner can change them.
     */
    public function edit(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        return Inertia::render('projects/settings', [
            'project' => $project->only(['id', 'name', 'key']),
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
