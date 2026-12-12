<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a member reorders a task within its status column', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo, 'position' => -1]);
    Task::factory()->for($project)->create(['title' => 'Order the badges', 'status' => Status::Todo, 'position' => 0]);
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo, 'position' => 1]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $releaseNotes]), [
        'status' => 'todo',
        'position' => 1,
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo.0.title', 'Book the venue')
        ->where('tasks.todo.1.title', 'Write the release notes')
        ->where('tasks.todo.2.title', 'Order the badges')
    );
});

test('a member moves a task into another status column', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo, 'position' => 0]);
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo, 'position' => 1]);
    Task::factory()->for($project)->create(['title' => 'Order the badges', 'status' => Status::Todo, 'position' => 2]);
    Task::factory()->for($project)->create(['title' => 'Fix the login bug', 'status' => Status::InProgress, 'position' => -3]);
    Task::factory()->for($project)->create(['title' => 'Update the logo', 'status' => Status::InProgress, 'position' => 4]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $releaseNotes]), [
        'status' => 'in_progress',
        'position' => 1,
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Book the venue', 'Order the badges'])
        ->where('tasks.in_progress', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Fix the login bug', 'Write the release notes', 'Update the logo'])
    );
});

test('a task dropped past the end of a column goes to the bottom', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo]);
    Task::factory()->for($project)->create(['title' => 'Fix the login bug', 'status' => Status::Done]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $releaseNotes]), [
        'status' => 'done',
        'position' => 99,
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo', [])
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Fix the login bug', 'Write the release notes'])
    );
});

test('a task from another project cannot be moved through this project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create();
    $otherTask = Task::factory()->for($otherProject)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $otherTask]), [
        'status' => 'done',
        'position' => 0,
    ]);

    $response->assertNotFound();
    expect($otherTask->fresh())->status->toBe(Status::Todo);
});

test('the status and position are required', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), []);

    $response->assertInvalid([
        'status' => 'The status field is required.',
        'position' => 'The position field is required.',
    ]);
});

test('a task cannot be moved to an unknown status', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'archived',
        'position' => 0,
    ]);

    $response->assertInvalid(['status' => 'The selected status is invalid.']);
    expect($task->fresh())->status->toBe(Status::Todo);
});

test('a task cannot be moved to a negative position', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
        'position' => -1,
    ]);

    $response->assertInvalid(['position' => 'The position field must be at least 0.']);
    expect($task->fresh())->status->toBe(Status::Todo);
});

test('non-members cannot move tasks and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
        'position' => 0,
    ]);

    $response->assertNotFound();
    expect($task->fresh())->status->toBe(Status::Todo);
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
        'position' => 0,
    ]);

    $response->assertRedirect(route('login'));
    expect($task->fresh())->status->toBe(Status::Todo);
});
