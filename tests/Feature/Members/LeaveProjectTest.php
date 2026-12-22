<?php

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();

    $response = $this->delete(route('projects.membership.destroy', $project));

    $response->assertRedirect(route('login'));
});

test('a member leaves a project and is unassigned from every task in it', function () {
    $member = User::factory()->create();
    $colleague = User::factory()->create();
    $project = Project::factory()->hasAttached([$member, $colleague], [], 'members')->create();
    $task = Task::factory()->for($project)->hasAttached([$member, $colleague], [], 'assignees')->create();

    $response = $this->actingAs($member)->delete(route('projects.membership.destroy', $project));

    $response->assertRedirect(route('home'));
    expect($project->hasMember($member))->toBeFalse();
    expect($task->assignees()->pluck('users.id')->all())->toBe([$colleague->id]);
});

test('after leaving a project the member lands on another of their projects', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $otherProject = Project::factory()->hasAttached($member, [], 'members')->create();
    $member->lastVisitedProject()->associate($project)->save();

    $response = $this->actingAs($member)
        ->followingRedirects()
        ->delete(route('projects.membership.destroy', $project));

    $response->assertInertia(fn (Assert $page) => $page
        ->component('projects/show')
        ->where('project.id', $otherProject->id)
    );
});

test('after leaving their only project the member is asked to create one', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($member)
        ->followingRedirects()
        ->delete(route('projects.membership.destroy', $project));

    $response->assertInertia(fn (Assert $page) => $page->component('projects/create'));
});

test('a member who leaves stays the creator of their tasks and the author of their comments', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    $task = Task::factory()->for($project)->for($member, 'creator')->create();
    Comment::factory()->for($task)->for($member, 'author')->create();

    $this->actingAs($member)->delete(route('projects.membership.destroy', $project));

    $this->actingAs($owner)->get(route('projects.tasks.show', [$project, $task]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('task.creator', ['id' => $member->id, 'name' => 'Ada Lovelace'])
            ->where('comments.0.author', ['id' => $member->id, 'name' => 'Ada Lovelace'])
        );
});

test('the owner cannot leave until ownership has been transferred', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();

    $response = $this->actingAs($owner)->delete(route('projects.membership.destroy', $project));

    $response->assertForbidden();
    expect($response->exception->getMessage())
        ->toBe('You own this project. Transfer ownership to another member before leaving.');
    expect($project->hasMember($owner))->toBeTrue();
});

test('non-members get a 404 when leaving a project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->delete(route('projects.membership.destroy', $project));

    $response->assertNotFound();
});
