<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

test('a member posts a markdown comment on a task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $body = "Shipped the **release notes**.\n\n- [x] Draft\n- [ ] Review";

    $response = $this->actingAs($user)->post(route('projects.tasks.comments.store', [$project, $task]), [
        'body' => $body,
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->comments()->sole())
        ->body->toBe($body)
        ->author_id->toBe($user->id)
        ->edited_at->toBeNull();
});

test('a comment mentioning a member is posted as written and notifies no one', function () {
    Notification::fake();
    Mail::fake();
    $user = User::factory()->create();
    $teammate = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->hasAttached([$user, $teammate], [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $body = "Thanks [mention id=\"{$teammate->id}\" label=\"Ada Lovelace\"], shipped.";

    $response = $this->actingAs($user)->post(route('projects.tasks.comments.store', [$project, $task]), [
        'body' => $body,
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->comments()->sole()->body)->toBe($body);
    Notification::assertNothingSent();
    Mail::assertNothingOutgoing();
});

test('a blank comment is not posted', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.comments.store', [$project, $task]), [
        'body' => '   ',
    ]);

    $response->assertInvalid(['body' => 'The body field is required.']);
    expect($task->comments()->exists())->toBeFalse();
});

test('a comment may not be longer than 65535 characters', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.comments.store', [$project, $task]), [
        'body' => str_repeat('a', 65536),
    ]);

    $response->assertInvalid(['body' => 'The body field must not be greater than 65535 characters.']);
    expect($task->comments()->exists())->toBeFalse();
});

test('a comment with an embedded data image is not posted', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.comments.store', [$project, $task]), [
        'body' => '![screenshot](data:image/png;base64,iVBORw0KGgo=)',
    ]);

    $response->assertInvalid(['body' => 'Images in the body must be uploaded, not embedded.']);
    expect($task->comments()->exists())->toBeFalse();
});

test('a comment cannot be posted through another project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'WEB']);
    $otherTask = Task::factory()->for($otherProject)->create();

    $response = $this->actingAs($user)->post('/projects/OPT/tasks/1/comments', [
        'body' => 'Posted through the wrong project',
    ]);

    $response->assertNotFound();
    expect($otherTask->comments()->exists())->toBeFalse();
});

test('non-members cannot comment and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.comments.store', [$project, $task]), [
        'body' => 'Let me in',
    ]);

    $response->assertNotFound();
    expect($task->comments()->exists())->toBeFalse();
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->post(route('projects.tasks.comments.store', [$project, $task]), [
        'body' => 'Let me in',
    ]);

    $response->assertRedirect(route('login'));
    expect($task->comments()->exists())->toBeFalse();
});
