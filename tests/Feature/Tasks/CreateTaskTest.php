<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('a member adds a task to a status column as its creator', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'in_progress',
    ]);

    $response->assertRedirect(route('projects.show', $project));
    expect(Task::sole())
        ->project_id->toBe($project->id)
        ->title->toBe('Write the release notes')
        ->status->toBe(Status::InProgress)
        ->creator_id->toBe($user->id)
        ->identifier->toBe('OPT-1');
});

test('a new task goes to the top of its column', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo, 'position' => -5]);
    Task::factory()->for($project)->create(['title' => 'Order the badges', 'status' => Status::Todo, 'position' => 3]);
    Task::factory()->for($project)->create(['title' => 'Fix the login bug', 'status' => Status::Backlog, 'position' => -10]);

    $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'todo',
    ]);

    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo.0.title', 'Write the release notes')
        ->where('tasks.todo.1.title', 'Book the venue')
        ->where('tasks.todo.2.title', 'Order the badges')
        ->where('tasks.backlog.0.title', 'Fix the login bug')
    );
});

test('each project numbers its tasks in its own sequence', function () {
    $user = User::factory()->create();
    $optigo = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    $website = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'WEB']);

    $this->actingAs($user);
    $this->post(route('projects.tasks.store', $optigo), ['title' => 'First', 'status' => 'todo']);
    $this->post(route('projects.tasks.store', $website), ['title' => 'Homepage', 'status' => 'todo']);
    $this->post(route('projects.tasks.store', $optigo), ['title' => 'Second', 'status' => 'backlog']);

    expect(Task::query()->orderBy('id')->get()->map->identifier->all())
        ->toBe(['OPT-1', 'WEB-1', 'OPT-2']);
});

test('a deleted task number is never reused', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);

    $this->actingAs($user);
    $this->post(route('projects.tasks.store', $project), ['title' => 'First', 'status' => 'todo']);
    $this->post(route('projects.tasks.store', $project), ['title' => 'Second', 'status' => 'todo']);
    Task::query()->where('title', 'Second')->sole()->delete();
    $this->post(route('projects.tasks.store', $project), ['title' => 'Third', 'status' => 'todo']);

    expect(Task::query()->where('title', 'Third')->sole()->identifier)->toBe('OPT-3');
});

test('the title and status are required', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => '   ',
    ]);

    $response->assertInvalid([
        'title' => 'The title field is required.',
        'status' => 'The status field is required.',
    ]);
    $this->assertDatabaseEmpty('tasks');
});

test('the title may not be longer than 255 characters', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => str_repeat('a', 256),
        'status' => 'todo',
    ]);

    $response->assertInvalid(['title' => 'The title field must not be greater than 255 characters.']);
    $this->assertDatabaseEmpty('tasks');
});

test('the status must be one of the board statuses', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'archived',
    ]);

    $response->assertInvalid(['status' => 'The selected status is invalid.']);
    $this->assertDatabaseEmpty('tasks');
});

test('non-members cannot add tasks and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'todo',
    ]);

    $response->assertNotFound();
    $this->assertDatabaseEmpty('tasks');
    expect($project->fresh()->last_task_number)->toBe(0);
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();

    $response = $this->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'todo',
    ]);

    $response->assertRedirect(route('login'));
    $this->assertDatabaseEmpty('tasks');
});
