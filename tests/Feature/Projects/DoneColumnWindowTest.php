<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('the done column shows only tasks completed in the last 14 days', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Shipped today', 'status' => Status::Done, 'position' => 0, 'completed_at' => '2026-12-15 09:00:00']);
    Task::factory()->for($project)->create(['title' => 'Shipped 14 days ago', 'status' => Status::Done, 'position' => 1, 'completed_at' => '2026-12-01 12:00:00']);
    Task::factory()->for($project)->create(['title' => 'Shipped just over 14 days ago', 'status' => Status::Done, 'position' => 2, 'completed_at' => '2026-12-01 11:59:59']);
    Task::factory()->for($project)->create(['title' => 'Still in progress', 'status' => Status::InProgress, 'created_at' => '2026-10-01 12:00:00']);

    $response = $this->actingAs($user)->get(route('projects.show', $project));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Shipped today', 'Shipped 14 days ago'])
        ->where('tasks.in_progress', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Still in progress'])
        ->where('showAllDone', false)
        ->where('doneWindowDays', 14)
    );
});

test('a task completed before the done window can still be opened by its url', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['title' => 'Shipped last month', 'status' => Status::Done, 'completed_at' => '2026-11-15 09:00:00']);

    $response = $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', [])
        ->where('task.title', 'Shipped last month')
    );
});

test('a member shows all done tasks, and the choice survives a reload', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Shipped today', 'status' => Status::Done, 'position' => 0, 'completed_at' => '2026-12-15 09:00:00']);
    Task::factory()->for($project)->create(['title' => 'Shipped last month', 'status' => Status::Done, 'position' => 1, 'completed_at' => '2026-11-15 09:00:00']);

    $response = $this->actingAs($user)->put(route('projects.done-column.update', $project), ['show_all' => true]);

    $response->assertRedirect(route('projects.show', $project));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Shipped today', 'Shipped last month'])
        ->where('showAllDone', true)
    );
});

test('a member goes back to recent done tasks only', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Shipped today', 'status' => Status::Done, 'completed_at' => '2026-12-15 09:00:00']);
    Task::factory()->for($project)->create(['title' => 'Shipped last month', 'status' => Status::Done, 'completed_at' => '2026-11-15 09:00:00']);
    $this->actingAs($user)->put(route('projects.done-column.update', $project), ['show_all' => true]);

    $this->put(route('projects.done-column.update', $project), ['show_all' => false]);

    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Shipped today'])
        ->where('showAllDone', false)
    );
});

test('showing all done tasks applies only to that project', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $optigo = Project::factory()->hasAttached($user, [], 'members')->create();
    $website = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($website)->create(['title' => 'Shipped last month', 'status' => Status::Done, 'completed_at' => '2026-11-15 09:00:00']);

    $this->actingAs($user)->put(route('projects.done-column.update', $optigo), ['show_all' => true]);

    $this->get(route('projects.show', $website))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', [])
        ->where('showAllDone', false)
    );
});

test('the show all choice is required', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['status' => Status::Done, 'completed_at' => '2026-11-15 09:00:00']);

    $response = $this->actingAs($user)->put(route('projects.done-column.update', $project), []);

    $response->assertInvalid(['show_all' => 'The show all field is required.']);
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', [])
        ->where('showAllDone', false)
    );
});

test('the show all choice must be true or false', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['status' => Status::Done, 'completed_at' => '2026-11-15 09:00:00']);

    $response = $this->actingAs($user)->put(route('projects.done-column.update', $project), ['show_all' => 'sometimes']);

    $response->assertInvalid(['show_all' => 'The show all field must be true or false.']);
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', [])
        ->where('showAllDone', false)
    );
});

test('non-members cannot change a project\'s done column and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->put(route('projects.done-column.update', $project), ['show_all' => true]);

    $response->assertNotFound();
    $project->members()->attach($user);
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page->where('showAllDone', false));
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();

    $response = $this->put(route('projects.done-column.update', $project), ['show_all' => true]);

    $response->assertRedirect(route('login'));
});

test('a task dropped below a card in the done column lands right below it, whatever the column hides', function () {
    $this->travelTo('2026-12-15 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Shipped last month', 'status' => Status::Done, 'position' => 0, 'completed_at' => '2026-11-15 09:00:00']);
    $today = Task::factory()->for($project)->create(['title' => 'Shipped today', 'status' => Status::Done, 'position' => 1, 'completed_at' => '2026-12-15 09:00:00']);
    Task::factory()->for($project)->create(['title' => 'Shipped two months ago', 'status' => Status::Done, 'position' => 2, 'completed_at' => '2026-10-15 09:00:00']);
    Task::factory()->for($project)->create(['title' => 'Shipped yesterday', 'status' => Status::Done, 'position' => 3, 'completed_at' => '2026-12-14 09:00:00']);
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::InProgress]);

    $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $releaseNotes]), [
        'status' => 'done',
        'after_task_id' => $today->id,
    ]);

    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Shipped today', 'Write the release notes', 'Shipped yesterday'])
    );
    $this->put(route('projects.done-column.update', $project), ['show_all' => true]);
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Shipped last month', 'Shipped today', 'Write the release notes', 'Shipped two months ago', 'Shipped yesterday'])
    );
});
