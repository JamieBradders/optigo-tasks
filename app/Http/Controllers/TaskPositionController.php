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
     * Move a Task to where it was dropped on the board, within the same Status column or into another one.
     */
    public function update(UpdateTaskPositionRequest $request, Project $project, Task $task): RedirectResponse
    {
        $project->moveTask($task, $request->enum('status', Status::class), $request->afterTask());

        return to_route('projects.show', $project);
    }
}
