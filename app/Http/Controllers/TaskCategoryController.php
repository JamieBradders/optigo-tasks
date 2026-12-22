<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTaskCategoryRequest;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class TaskCategoryController extends Controller
{
    /**
     * Create a Category from the Task's detail dialog, in the palette's next colour, and apply it to the Task alongside its others.
     */
    public function store(StoreTaskCategoryRequest $request, Project $project, Task $task): RedirectResponse
    {
        DB::transaction(function () use ($request, $project, $task): void {
            $category = $project->categories()->create([
                'name' => $request->validated('name'),
                'color' => $project->nextCategoryColor(),
            ]);

            $task->categories()->attach($category);
        });

        return to_route('projects.tasks.show', [$project, $task]);
    }
}
