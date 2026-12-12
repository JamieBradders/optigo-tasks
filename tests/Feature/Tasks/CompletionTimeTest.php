<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('dragging a task into done records when it was completed', function () {
    $this->travelTo('2026-12-12 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::InProgress]);

    $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
    ]);

    expect($task->fresh()->completed_at->toDateTimeString())->toBe('2026-12-12 12:00:00');
});

test('choosing done from the status dropdown records when the task was completed', function () {
    $this->travelTo('2026-12-12 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo]);

    $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'status' => 'done',
    ]);

    expect($task->fresh()->completed_at->toDateTimeString())->toBe('2026-12-12 12:00:00');
});

test('adding a task straight to done records when it was completed', function () {
    $this->travelTo('2026-12-12 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'done',
    ]);

    expect(Task::sole()->completed_at->toDateTimeString())->toBe('2026-12-12 12:00:00');
});

test('dragging a task out of done clears its completion time', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Done, 'completed_at' => '2026-12-01 09:00:00']);

    $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'in_progress',
    ]);

    expect($task->fresh()->completed_at)->toBeNull();
});

test('choosing another status from the dropdown clears a done task\'s completion time', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Done, 'completed_at' => '2026-12-01 09:00:00']);

    $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'status' => 'todo',
    ]);

    expect($task->fresh()->completed_at)->toBeNull();
});

test('reordering a task within done keeps its completion time', function () {
    $this->travelTo('2026-12-12 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['status' => Status::Done, 'position' => 0, 'completed_at' => '2026-12-10 09:00:00']);
    $task = Task::factory()->for($project)->create(['status' => Status::Done, 'position' => 1, 'completed_at' => '2026-12-01 09:00:00']);

    $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
    ]);

    expect($task->fresh()->completed_at->toDateTimeString())->toBe('2026-12-01 09:00:00');
});
