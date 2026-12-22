<?php

namespace App\Http\Controllers;

use App\Concerns\ShowsProjectBoard;
use App\Enums\CategoryColor;
use App\Http\Requests\DestroyProjectRequest;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    use ShowsProjectBoard;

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
     * Show the Project's settings. Every Member can see them and manage the Categories; only the Owner can change the rest.
     */
    public function edit(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        $canManageMembers = $request->user()->can('manageMembers', $project);

        return Inertia::render('projects/settings', [
            'project' => $project->only(['id', 'name', 'key']),
            'owner' => $project->owner->only(['id', 'name']),
            'members' => $project->members()
                ->orderByRaw('users.id = ? desc', [$project->owner_id])
                ->orderBy('name')
                ->orderBy('users.id')
                ->get()
                ->map(fn (User $member): array => [
                    ...$member->only(['id', 'name', 'email']),
                    'is_owner' => $project->isOwnedBy($member),
                ])
                ->all(),
            'invitations' => $project->invitations()
                ->orderBy('email')
                ->get()
                ->map(fn (Invitation $invitation): array => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                    'expires_on' => $invitation->expires_at->format('j M Y'),
                    'is_expired' => $invitation->isExpired(),
                    'url' => $canManageMembers ? $invitation->url() : null,
                ])
                ->all(),
            'categories' => $this->projectCategories($project),
            'categoryColors' => CategoryColor::options(),
            'nextCategoryColor' => $project->nextCategoryColor()->value,
            'can' => [
                'update' => $request->user()->can('update', $project),
                'delete' => $request->user()->can('delete', $project),
                'manageMembers' => $canManageMembers,
                'leave' => $request->user()->can('leave', $project),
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
