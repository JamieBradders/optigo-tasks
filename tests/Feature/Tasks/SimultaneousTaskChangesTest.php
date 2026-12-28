<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;

test('when two members move a task at once, it ends up where the last move put it', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);
    $lastTodo = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 1]);
    $doneTask = Task::factory()->for($project)->create(['status' => Status::Done, 'position' => 0]);
    $taskSeenBySam = Task::query()->findOrFail($task->id);
    $taskSeenByAlex = Task::query()->findOrFail($task->id);

    $project->moveTask($taskSeenBySam, Status::Done, after: $doneTask);
    $project->moveTask($taskSeenByAlex, Status::Todo, after: $lastTodo);

    expect($project->tasks()->where('status', Status::Todo)->orderBy('position')->pluck('position', 'id')->all())
        ->toBe([$lastTodo->id => 0, $task->id => 1])
        ->and($task->fresh()->completed_at)->toBeNull();
});
