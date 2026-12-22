<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ProjectMembershipController extends Controller
{
    /**
     * Let the current Member leave the Project, unassigning them from its Tasks, then send them to where they should land.
     */
    public function destroy(Request $request, Project $project): RedirectResponse
    {
        Gate::authorize('leave', $project);

        $project->removeMember($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('You left :project.', ['project' => $project->name])]);

        return to_route('home');
    }
}
