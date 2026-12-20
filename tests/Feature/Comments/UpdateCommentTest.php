<?php

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('the author edits their comment and it is marked as edited', function () {
    $this->travelTo('2026-12-12 12:00:00');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->for($user, 'author')->create(['body' => 'Draft is reday.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => 'Draft is **ready**.',
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($comment->fresh())
        ->body->toBe('Draft is **ready**.')
        ->edited_at->toEqual(now());
});

test('a comment cannot be edited to be blank', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->for($user, 'author')->create(['body' => 'Draft is ready.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => '',
    ]);

    $response->assertInvalid(['body' => 'The body field is required.']);
    expect($comment->fresh())
        ->body->toBe('Draft is ready.')
        ->edited_at->toBeNull();
});

test('a comment may not be edited to be longer than 65535 characters', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->for($user, 'author')->create(['body' => 'Draft is ready.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => str_repeat('a', 65536),
    ]);

    $response->assertInvalid(['body' => 'The body field must not be greater than 65535 characters.']);
    expect($comment->fresh()->body)->toBe('Draft is ready.');
});

test('a comment cannot be edited to embed a data image', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->for($user, 'author')->create(['body' => 'Draft is ready.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => '![screenshot](data:image/png;base64,iVBORw0KGgo=)',
    ]);

    $response->assertInvalid(['body' => 'Images in the body must be uploaded, not embedded.']);
    expect($comment->fresh())
        ->body->toBe('Draft is ready.')
        ->edited_at->toBeNull();
});

test('members cannot edit someone else\'s comment', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->create(['body' => 'Draft is ready.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => 'Rewritten by someone else',
    ]);

    $response->assertForbidden();
    expect($comment->fresh()->body)->toBe('Draft is ready.');
});

test('the owner cannot edit another member\'s comment', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->create(['body' => 'Draft is ready.']);

    $response = $this->actingAs($owner)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => 'Rewritten by the owner',
    ]);

    $response->assertForbidden();
    expect($comment->fresh()->body)->toBe('Draft is ready.');
});

test('a comment cannot be edited through another task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for(Task::factory()->for($project))->for($user, 'author')->create(['body' => 'Draft is ready.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => 'Edited through the wrong task',
    ]);

    $response->assertNotFound();
    expect($comment->fresh()->body)->toBe('Draft is ready.');
});

test('non-members cannot edit comments and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->for($user, 'author')->create(['body' => 'Draft is ready.']);

    $response = $this->actingAs($user)->patch(route('projects.tasks.comments.update', [$project, $task, $comment]), [
        'body' => 'Edited after leaving',
    ]);

    $response->assertNotFound();
    expect($comment->fresh()->body)->toBe('Draft is ready.');
});

test('guests are redirected to the login page', function () {
    $comment = Comment::factory()->create(['body' => 'Draft is ready.']);

    $response = $this->patch(route('projects.tasks.comments.update', [$comment->task->project, $comment->task, $comment]), [
        'body' => 'Hijacked',
    ]);

    $response->assertRedirect(route('login'));
    expect($comment->fresh()->body)->toBe('Draft is ready.');
});
