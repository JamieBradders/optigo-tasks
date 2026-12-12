<?php

namespace App\Http\Controllers;

use App\Enums\Status;
use App\Http\Requests\UpdateTaskPositionRequest;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;

class TaskPositionController extends Controller
{
    /**
     * Move a Task to a position in a Status column, within the same column or into another one.
     */
    public function update(UpdateTaskPositionRequest $request, Project $project, Task $task): RedirectResponse
    {
        $project->moveTask($task, $request->enum('status', Status::class), $request->integer('position'));

        return to_route('projects.show', $project);
    }
}
