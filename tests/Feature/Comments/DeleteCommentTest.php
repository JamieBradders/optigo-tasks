<?php

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('the author permanently deletes their comment', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->for($user, 'author')->create();
    $otherComment = Comment::factory()->for($task)->create();

    $response = $this->actingAs($user)->delete(route('projects.tasks.comments.destroy', [$project, $task, $comment]));

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    $this->assertModelMissing($comment);
    $this->assertModelExists($otherComment);
});

test('the owner deletes another member\'s comment', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->create();

    $response = $this->actingAs($owner)->delete(route('projects.tasks.comments.destroy', [$project, $task, $comment]));

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    $this->assertModelMissing($comment);
});

test('members cannot delete someone else\'s comment', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->create();

    $response = $this->actingAs($user)->delete(route('projects.tasks.comments.destroy', [$project, $task, $comment]));

    $response->assertForbidden();
    $this->assertModelExists($comment);
});

test('a comment cannot be deleted through another task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for(Task::factory()->for($project))->for($user, 'author')->create();

    $response = $this->actingAs($user)->delete(route('projects.tasks.comments.destroy', [$project, $task, $comment]));

    $response->assertNotFound();
    $this->assertModelExists($comment);
});

test('non-members cannot delete comments and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();
    $comment = Comment::factory()->for($task)->for($user, 'author')->create();

    $response = $this->actingAs($user)->delete(route('projects.tasks.comments.destroy', [$project, $task, $comment]));

    $response->assertNotFound();
    $this->assertModelExists($comment);
});

test('guests are redirected to the login page', function () {
    $comment = Comment::factory()->create();

    $response = $this->delete(route('projects.tasks.comments.destroy', [$comment->task->project, $comment->task, $comment]));

    $response->assertRedirect(route('login'));
    $this->assertModelExists($comment);
});
