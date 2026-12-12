<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a member reorders a task within its status column', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $venue = Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo, 'position' => -1]);
    Task::factory()->for($project)->create(['title' => 'Order the badges', 'status' => Status::Todo, 'position' => 0]);
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo, 'position' => 1]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $releaseNotes]), [
        'status' => 'todo',
        'after_task_id' => $venue->id,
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
    $loginBug = Task::factory()->for($project)->create(['title' => 'Fix the login bug', 'status' => Status::InProgress, 'position' => -3]);
    Task::factory()->for($project)->create(['title' => 'Update the logo', 'status' => Status::InProgress, 'position' => 4]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $releaseNotes]), [
        'status' => 'in_progress',
        'after_task_id' => $loginBug->id,
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Book the venue', 'Order the badges'])
        ->where('tasks.in_progress', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Fix the login bug', 'Write the release notes', 'Update the logo'])
    );
});

test('a task dropped with no card above it goes to the top of the column', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo]);
    Task::factory()->for($project)->create(['title' => 'Fix the login bug', 'status' => Status::Done, 'position' => 0]);
    Task::factory()->for($project)->create(['title' => 'Update the logo', 'status' => Status::Done, 'position' => 1]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $releaseNotes]), [
        'status' => 'done',
        'after_task_id' => null,
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo', [])
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Write the release notes', 'Fix the login bug', 'Update the logo'])
    );
});

test('a task from another project cannot be moved through this project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create();
    $otherTask = Task::factory()->for($otherProject)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $otherTask]), [
        'status' => 'done',
    ]);

    $response->assertNotFound();
    expect($otherTask->fresh())->status->toBe(Status::Todo);
});

test('the status is required', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), []);

    $response->assertInvalid(['status' => 'The status field is required.']);
});

test('a task cannot be moved to an unknown status', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'archived',
    ]);

    $response->assertInvalid(['status' => 'The selected status is invalid.']);
    expect($task->fresh())->status->toBe(Status::Todo);
});

test('a task cannot be placed below a task in another column', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);
    $backlogTask = Task::factory()->for($project)->create(['status' => Status::Backlog, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
        'after_task_id' => $backlogTask->id,
    ]);

    $response->assertInvalid(['after_task_id' => 'The selected after task id is invalid.']);
    expect($task->fresh())->status->toBe(Status::Todo);
});

test('a task cannot be placed below a task from another project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);
    $otherProjectTask = Task::factory()->create(['status' => Status::Done]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
        'after_task_id' => $otherProjectTask->id,
    ]);

    $response->assertInvalid(['after_task_id' => 'The selected after task id is invalid.']);
    expect($task->fresh())->status->toBe(Status::Todo);
});

test('a task cannot be placed below itself', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 1]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'todo',
        'after_task_id' => $task->id,
    ]);

    $response->assertInvalid(['after_task_id' => 'The selected after task id is invalid.']);
    expect($task->fresh())->position->toBe(1);
});

test('non-members cannot move tasks and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
    ]);

    $response->assertNotFound();
    expect($task->fresh())->status->toBe(Status::Todo);
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $response = $this->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'done',
    ]);

    $response->assertRedirect(route('login'));
    expect($task->fresh())->status->toBe(Status::Todo);
});
