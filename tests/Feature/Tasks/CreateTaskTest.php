<?php

use App\Enums\Status;
use App\Models\Category;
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

test('a member creates a task with every field filled in', function () {
    $user = User::factory()->create();
    $ada = User::factory()->create(['name' => 'Ada Lovelace']);
    $grace = User::factory()->create(['name' => 'Grace Hopper']);
    $project = Project::factory()->hasAttached([$user, $ada, $grace], [], 'members')->create(['key' => 'OPT']);
    $bug = Category::factory()->for($project)->create(['name' => 'Bug']);
    $frontend = Category::factory()->for($project)->create(['name' => 'Frontend']);
    Task::factory()->for($project)->create(['status' => Status::Backlog, 'position' => -3]);

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Fix the login redirect',
        'description' => "Users land on **the wrong page** after signing in.\n\n- Check the intended URL",
        'status' => 'backlog',
        'assignee_ids' => [$ada->id, $grace->id],
        'category_ids' => [$bug->id, $frontend->id],
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.backlog.0.identifier', 'OPT-2')
        ->where('tasks.backlog.0.title', 'Fix the login redirect')
        ->where('tasks.backlog.0.assignees.0.name', 'Ada Lovelace')
        ->where('tasks.backlog.0.assignees.1.name', 'Grace Hopper')
        ->where('tasks.backlog.0.categories.0.name', 'Bug')
        ->where('tasks.backlog.0.categories.1.name', 'Frontend')
    );
    expect(Task::query()->where('title', 'Fix the login redirect')->sole())
        ->description->toBe("Users land on **the wrong page** after signing in.\n\n- Check the intended URL")
        ->creator_id->toBe($user->id);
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

test('a task that cannot be saved does not use up a number', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::creating(fn (): bool => false);

    expect(fn () => $project->addTask(['title' => 'Write the release notes', 'status' => Status::Todo], $user))
        ->toThrow(RuntimeException::class, 'The Task could not be saved.');

    $this->assertDatabaseEmpty('tasks');
    expect($project->fresh()->last_task_number)->toBe(0);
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

test('a description with an embedded data image is refused', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'description' => "Before\n\n![screenshot](data:image/png;base64,iVBORw0KGgo=)",
        'status' => 'todo',
    ]);

    $response->assertInvalid(['description' => 'Images in the description must be uploaded, not embedded.']);
    $this->assertDatabaseEmpty('tasks');
});

test('assigning someone who is not a member of the project is refused', function () {
    $user = User::factory()->create();
    $outsider = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Project::factory()->hasAttached([$user, $outsider], [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'todo',
        'assignee_ids' => [$user->id, $outsider->id],
    ]);

    $response->assertInvalid(['assignee_ids.1' => 'Only members of this project can be assigned.']);
    $this->assertDatabaseEmpty('tasks');
});

test('applying another project\'s category is refused', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create();
    $category = Category::factory()->for($project)->create();
    $otherCategory = Category::factory()->for($otherProject)->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.store', $project), [
        'title' => 'Write the release notes',
        'status' => 'todo',
        'category_ids' => [$category->id, $otherCategory->id],
    ]);

    $response->assertInvalid(['category_ids.1' => 'Only this project\'s categories can be applied.']);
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
