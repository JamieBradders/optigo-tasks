<?php

use App\Enums\Status;
use App\Models\Category;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

test('a member renames a task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['title' => 'Write the notes', 'status' => Status::Todo, 'position' => 2]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'title' => 'Write the release notes',
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->fresh())
        ->title->toBe('Write the release notes')
        ->status->toBe(Status::Todo)
        ->position->toBe(2);
});

test('a task cannot be renamed to a blank title', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['title' => 'Write the release notes']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'title' => '   ',
    ]);

    $response->assertInvalid(['title' => 'The title field is required.']);
    expect($task->fresh()->title)->toBe('Write the release notes');
});

test('a task title may not be longer than 255 characters', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['title' => 'Write the release notes']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'title' => str_repeat('a', 256),
    ]);

    $response->assertInvalid(['title' => 'The title field must not be greater than 255 characters.']);
    expect($task->fresh()->title)->toBe('Write the release notes');
});

test('a member saves a markdown description', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo]);
    $description = "## Goal\n\nShip the **release notes** with the [changelog](https://example.com/changelog).\n\n- [x] Draft\n- [ ] Review";

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'description' => $description,
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->fresh())
        ->description->toBe($description)
        ->title->toBe('Write the release notes')
        ->status->toBe(Status::Todo);
});

test('a description mentioning a member is saved as written and notifies no one', function () {
    Notification::fake();
    Mail::fake();
    $user = User::factory()->create();
    $teammate = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->hasAttached([$user, $teammate], [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $description = "Ask [mention id=\"{$teammate->id}\" label=\"Ada Lovelace\"] to review.";

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'description' => $description,
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->fresh()->description)->toBe($description);
    Notification::assertNothingSent();
    Mail::assertNothingOutgoing();
});

test('a member clears a task\'s description', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['description' => 'Ship the release notes.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'description' => '',
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->fresh()->description)->toBeNull();
});

test('a task description may not be longer than 65535 characters', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['description' => 'Ship the release notes.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'description' => str_repeat('a', 65536),
    ]);

    $response->assertInvalid(['description' => 'The description field must not be greater than 65535 characters.']);
    expect($task->fresh()->description)->toBe('Ship the release notes.');
});

test('a description with an embedded data image is refused', function (string $description) {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['description' => 'Ship the release notes.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'description' => $description,
    ]);

    $response->assertInvalid(['description' => 'Images in the description must be uploaded, not embedded.']);
    expect($task->fresh()->description)->toBe('Ship the release notes.');
})->with([
    'a markdown image' => "Before\n\n![screenshot](data:image/png;base64,iVBORw0KGgo=)",
    'a markdown image in angle brackets' => '![screenshot](<data:image/png;base64,iVBORw0KGgo=>)',
    'a markdown image with an upper-case scheme' => '![screenshot]( DATA:image/png;base64,iVBORw0KGgo=)',
    'a reference-style image' => "![screenshot][shot]\n\n[shot]: data:image/png;base64,iVBORw0KGgo=",
    'a markdown image with brackets in its alt text' => '![a [b] c](data:image/png;base64,iVBORw0KGgo=)',
    'a markdown image with an escaped bracket in its alt text' => '![a\\]b](data:image/png;base64,iVBORw0KGgo=)',
    'an html image' => '<img alt="screenshot" src="data:image/png;base64,iVBORw0KGgo=">',
    'an html image with a srcset' => '<img alt="screenshot" srcset="data:image/png;base64,iVBORw0KGgo= 2x">',
]);

test('a description may link to uploaded images and mention data urls in its text', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $description = "![screenshot](/projects/{$project->id}/images/screenshot.png)\n\nNever paste `data:image/png` URLs.";

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'description' => $description,
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->fresh()->description)->toBe($description);
});

test('changing a task\'s status moves it to the top of its new column', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo, 'position' => 0]);
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo, 'position' => 1]);
    Task::factory()->for($project)->create(['title' => 'Fix the login bug', 'status' => Status::Done, 'position' => -2]);
    Task::factory()->for($project)->create(['title' => 'Update the logo', 'status' => Status::Done, 'position' => 5]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $releaseNotes]), [
        'status' => 'done',
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $releaseNotes]));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Book the venue'])
        ->where('tasks.done', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Write the release notes', 'Fix the login bug', 'Update the logo'])
    );
});

test('choosing a task\'s current status leaves it where it is', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Task::factory()->for($project)->create(['title' => 'Book the venue', 'status' => Status::Todo, 'position' => 0]);
    $releaseNotes = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo, 'position' => 1]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $releaseNotes]), [
        'status' => 'todo',
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $releaseNotes]));
    $this->get(route('projects.show', $project))->assertInertia(fn (Assert $page) => $page
        ->where('tasks.todo', fn ($tasks) => collect($tasks)->pluck('title')->all() === ['Book the venue', 'Write the release notes'])
    );
});

test('when part of a task update fails, none of it is saved', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $category = Category::factory()->for($project)->create();
    $task = Task::factory()->for($project)->create(['title' => 'Write the notes', 'status' => Status::Todo]);
    Task::updating(function (Task $task): void {
        throw_if($task->isDirty('status'), RuntimeException::class, 'The disk is full.');
    });

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'title' => 'Write the release notes',
        'assignee_ids' => [$user->id],
        'category_ids' => [$category->id],
        'status' => 'done',
    ]);

    $response->assertServerError();
    expect($task->fresh())
        ->title->toBe('Write the notes')
        ->status->toBe(Status::Todo)
        ->assignees->toBeEmpty()
        ->categories->toBeEmpty();
});

test('a task cannot be given an unknown status', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'status' => 'archived',
    ]);

    $response->assertInvalid(['status' => 'The selected status is invalid.']);
    expect($task->fresh()->status)->toBe(Status::Todo);
});

test('a task cannot be changed through another project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'WEB']);
    $otherTask = Task::factory()->for($otherProject)->create(['title' => 'Write the release notes']);

    $response = $this->actingAs($user)->patch('/projects/OPT/tasks/1', [
        'title' => 'Renamed through the wrong project',
    ]);

    $response->assertNotFound();
    expect($otherTask->fresh()->title)->toBe('Write the release notes');
});

test('non-members cannot change tasks and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['title' => 'Write the release notes', 'status' => Status::Todo]);

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'title' => 'Hijacked',
        'status' => 'done',
    ]);

    $response->assertNotFound();
    expect($task->fresh())
        ->title->toBe('Write the release notes')
        ->status->toBe(Status::Todo);
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create(['title' => 'Write the release notes']);

    $response = $this->patch(route('projects.tasks.update', [$project, $task]), [
        'title' => 'Hijacked',
    ]);

    $response->assertRedirect(route('login'));
    expect($task->fresh()->title)->toBe('Write the release notes');
});
