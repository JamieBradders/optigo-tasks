<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();

    $response = $this->get(route('projects.show', $project));

    $response->assertRedirect(route('login'));
});

test('members see the board with the four statuses in order', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->actingAs($user)->get(route('projects.show', $project));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('projects/show')
        ->where('project', ['id' => $project->id, 'name' => 'Optigo', 'key' => 'OPT'])
        ->where('statuses', [
            ['value' => 'backlog', 'label' => 'Backlog'],
            ['value' => 'todo', 'label' => 'Todo'],
            ['value' => 'in_progress', 'label' => 'In Progress'],
            ['value' => 'done', 'label' => 'Done'],
        ])
    );
});

test('the board shows each status column\'s tasks in their saved order', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    $roadmap = Task::factory()->for($project)->create(['title' => 'Draft the roadmap', 'status' => Status::Todo, 'position' => 2]);
    $loginBug = Task::factory()->for($project)->create(['title' => 'Fix the login bug', 'status' => Status::InProgress, 'position' => 0]);
    $venue = Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo, 'position' => -1]);
    $badges = Task::factory()->for($project)->create(['title' => 'Order the badges', 'status' => Status::Todo, 'position' => 1]);
    Task::factory()->create(['title' => 'Another project\'s task']);

    $response = $this->actingAs($user)->get(route('projects.show', $project));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('tasks.backlog', [])
        ->where('tasks.todo', [
            ['id' => $venue->id, 'number' => 3, 'identifier' => 'OPT-3', 'title' => 'Book the venue', 'assignees' => []],
            ['id' => $badges->id, 'number' => 4, 'identifier' => 'OPT-4', 'title' => 'Order the badges', 'assignees' => []],
            ['id' => $roadmap->id, 'number' => 1, 'identifier' => 'OPT-1', 'title' => 'Draft the roadmap', 'assignees' => []],
        ])
        ->where('tasks.in_progress', [
            ['id' => $loginBug->id, 'number' => 2, 'identifier' => 'OPT-2', 'title' => 'Fix the login bug', 'assignees' => []],
        ])
        ->where('tasks.done', [])
    );
});

test('the board offers its project\'s members, by name, to mention', function () {
    $user = User::factory()->create(['name' => 'Grace Hopper']);
    $teammate = User::factory()->create(['name' => 'Ada Lovelace']);
    $outsider = User::factory()->create(['name' => 'Alan Turing']);
    $project = Project::factory()->for($user, 'owner')->hasAttached($teammate, [], 'members')->create();
    Project::factory()->for($user, 'owner')->hasAttached($outsider, [], 'members')->create();

    $response = $this->actingAs($user)->get(route('projects.show', $project));

    $response->assertInertia(fn (Assert $page) => $page->where('members', [
        ['id' => $teammate->id, 'name' => 'Ada Lovelace'],
        ['id' => $user->id, 'name' => 'Grace Hopper'],
    ]));
});

test('viewing a board remembers it as the last-visited project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->get(route('projects.show', $project));

    expect($user->fresh()->last_visited_project_id)->toBe($project->id);
});

test('non-members get a 404 for the board', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->get(route('projects.show', $project));

    $response->assertNotFound();
    expect($user->fresh()->last_visited_project_id)->toBeNull();
});

test('the sidebar lists only the projects the user is a member of, by name', function () {
    $user = User::factory()->create();
    $zebraProject = Project::factory()->for($user, 'owner')->create(['name' => 'Zebra', 'key' => 'ZEB']);
    $alphaProject = Project::factory()->hasAttached($user, [], 'members')->create(['name' => 'Alpha', 'key' => 'ALP']);
    Project::factory()->create(['name' => 'Hidden']);

    $response = $this->actingAs($user)->get(route('projects.show', $alphaProject));

    $response->assertInertia(fn (Assert $page) => $page->where('projects', [
        ['id' => $alphaProject->id, 'name' => 'Alpha', 'key' => 'ALP'],
        ['id' => $zebraProject->id, 'name' => 'Zebra', 'key' => 'ZEB'],
    ]));
});
