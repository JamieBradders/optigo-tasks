<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;

class TaskController extends Controller
{
    /**
     * Add a Task to the top of its Status column, with the current user as its Creator.
     */
    public function store(StoreTaskRequest $request, Project $project): RedirectResponse
    {
        $project->addTask($request->validated(), $request->user());

        return to_route('projects.show', $project);
    }
}
