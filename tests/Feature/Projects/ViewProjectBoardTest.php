<?php

use App\Models\Project;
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
