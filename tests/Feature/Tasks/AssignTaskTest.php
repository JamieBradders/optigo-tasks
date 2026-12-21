<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('a member assigns a task to several members of its project', function () {
    $user = User::factory()->create();
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $grace = User::factory()->create(['name' => 'Grace Hopper']);
    $project = Project::factory()->hasAttached([$user, $ada, $grace], [], 'members')->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'assignee_ids' => [$ada->id, $grace->id],
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->assignees()->pluck('users.id')->sort()->values()->all())->toBe([$ada->id, $grace->id]);
});

test('a member unassigns one of a task\'s assignees', function () {
    $user = User::factory()->create();
    $ada = User::factory()->create();
    $grace = User::factory()->create();
    $project = Project::factory()->hasAttached([$user, $ada, $grace], [], 'members')->create();
    $task = Task::factory()->for($project)->hasAttached([$ada, $grace], [], 'assignees')->create();

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'assignee_ids' => [$grace->id],
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->assignees()->pluck('users.id')->all())->toBe([$grace->id]);
});

test('a member unassigns everyone from a task', function () {
    $user = User::factory()->create();
    $ada = User::factory()->create();
    $project = Project::factory()->hasAttached([$user, $ada], [], 'members')->create();
    $task = Task::factory()->for($project)->hasAttached($ada, [], 'assignees')->create();

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'assignee_ids' => [],
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->assignees()->exists())->toBeFalse();
});

test('assigning someone who is not a member of the task\'s project is refused', function () {
    $user = User::factory()->create();
    $ada = User::factory()->create();
    $outsider = User::factory()->create();
    $project = Project::factory()->hasAttached([$user, $ada], [], 'members')->create();
    Project::factory()->hasAttached([$user, $outsider], [], 'members')->create();
    $task = Task::factory()->for($project)->hasAttached($ada, [], 'assignees')->create();

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'assignee_ids' => [$ada->id, $outsider->id],
    ]);

    $response->assertInvalid(['assignee_ids.1' => 'Only members of this project can be assigned.']);
    expect($task->assignees()->pluck('users.id')->all())->toBe([$ada->id]);
});
