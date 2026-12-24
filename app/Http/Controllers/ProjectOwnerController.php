<?php

namespace App\Http\Controllers;

use App\Http\Requests\TransferOwnershipRequest;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProjectOwnerController extends Controller
{
    /**
     * Make another Member the Project's Owner, straight away. The previous Owner stays a Member.
     */
    public function update(TransferOwnershipRequest $request, Project $project): RedirectResponse
    {
        $newOwner = User::findOrFail($request->safe()->integer('owner_id'));

        $project->owner()->associate($newOwner)->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name now owns the project.', ['name' => $newOwner->name])]);

        return to_route('projects.members.index', $project);
    }
}
