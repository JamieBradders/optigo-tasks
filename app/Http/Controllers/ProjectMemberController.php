<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class ProjectMemberController extends Controller
{
    /**
     * Remove the Member from the Project, unassigning them from its Tasks, and return the Owner to the Project's settings.
     */
    public function destroy(Project $project, User $member): RedirectResponse
    {
        Gate::authorize('removeMember', [$project, $member]);

        $project->removeMember($member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name was removed from the project.', ['name' => $member->name])]);

        return to_route('projects.edit', $project);
    }
}
