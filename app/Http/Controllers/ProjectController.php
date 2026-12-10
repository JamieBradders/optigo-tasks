<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Http\Requests\StoreProjectRequest;
use App\Models\Project;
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
        ]);
    }
}
