<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a member opens a task over its project board', function () {
    $this->travelTo('2026-12-12 12:00:00');
    $user = User::factory()->create();
    $creator = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['name' => 'Optigo', 'key' => 'OPT']);
    Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo]);
    $task = Task::factory()->for($project)->for($creator, 'creator')->create([
        'title' => 'Write the release notes',
        'description' => "## Goal\n\nShip the **release notes**.",
        'status' => Status::InProgress,
        'created_at' => now()->subHours(3),
    ]);

    $response = $this->actingAs($user)->get("/projects/OPT/tasks/{$task->number}");

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('projects/show')
        ->where('project', ['id' => $project->id, 'name' => 'Optigo', 'key' => 'OPT'])
        ->where('tasks.todo.0.title', 'Book the venue')
        ->where('tasks.in_progress.0.title', 'Write the release notes')
        ->where('task', [
            'id' => $task->id,
            'number' => 2,
            'identifier' => 'OPT-2',
            'title' => 'Write the release notes',
            'description' => "## Goal\n\nShip the **release notes**.",
            'status' => 'in_progress',
            'creator' => ['id' => $creator->id, 'name' => 'Ada Lovelace'],
            'assignees' => [],
            'categories' => [],
            'created_at_diff' => '3 hours ago',
        ])
    );
});

test('a task whose creator deleted their account shows no creator', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['creator_id' => null]);

    $response = $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]));

    $response->assertInertia(fn (Assert $page) => $page->where('task.creator', null));
});

test('opening a task remembers its project as the last-visited project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();

    $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]));

    expect($user->fresh()->last_visited_project_id)->toBe($project->id);
});

test('an unknown task number gets a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->get('/projects/OPT/tasks/99');

    $response->assertNotFound();
});

test('a task cannot be opened through another project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'WEB']);
    Task::factory()->for($otherProject)->create();

    $response = $this->actingAs($user)->get('/projects/OPT/tasks/1');

    $response->assertNotFound();
});

test('non-members get a 404 for a task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]));

    $response->assertNotFound();
    expect($user->fresh()->last_visited_project_id)->toBeNull();
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->get(route('projects.tasks.show', [$project, $task]));

    $response->assertRedirect(route('login'));
});
