<?php

use App\Models\Comment;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->delete(route('projects.members.destroy', [$project, $member]));

    $response->assertRedirect(route('login'));
    expect($project->hasMember($member))->toBeTrue();
});

test('the owner removes a member, who is unassigned from every task in the project', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    $task = Task::factory()->for($project)->hasAttached([$owner, $member], [], 'assignees')->create();

    $response = $this->actingAs($owner)->delete(route('projects.members.destroy', [$project, $member]));

    $response->assertRedirect(route('projects.members.index', $project));
    expect($project->hasMember($member))->toBeFalse();
    expect($task->assignees()->pluck('users.id')->all())->toBe([$owner->id]);
});

test('removing a member leaves their assignments in other projects alone', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    $otherProject = Project::factory()->hasAttached($member, [], 'members')->create();
    $otherTask = Task::factory()->for($otherProject)->hasAttached($member, [], 'assignees')->create();

    $this->actingAs($owner)->delete(route('projects.members.destroy', [$project, $member]));

    expect($otherProject->hasMember($member))->toBeTrue();
    expect($otherTask->assignees()->pluck('users.id')->all())->toBe([$member->id]);
});

test('a removed member stays the creator of their tasks and the author of their comments', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    $task = Task::factory()->for($project)->for($member, 'creator')->create();
    Comment::factory()->for($task)->for($member, 'author')->create();

    $this->actingAs($owner)->delete(route('projects.members.destroy', [$project, $member]));

    $this->actingAs($owner)->get(route('projects.tasks.show', [$project, $task]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('task.creator', ['id' => $member->id, 'name' => 'Ada Lovelace'])
            ->where('comments.0.author', ['id' => $member->id, 'name' => 'Ada Lovelace'])
        );
});

test('a removed member who is invited again rejoins with no assignments', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create(['email' => 'ada@example.com']);
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    $task = Task::factory()->for($project)->hasAttached($member, [], 'assignees')->create();
    $this->actingAs($owner)->delete(route('projects.members.destroy', [$project, $member]));
    $invitation = Invitation::factory()->for($project)->create(['email' => 'ada@example.com']);

    $this->actingAs($member)->post(route('invitations.accept', $invitation->token));

    expect($project->hasMember($member))->toBeTrue();
    expect($task->assignees()->exists())->toBeFalse();
});

test('the owner cannot remove themselves', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();

    $response = $this->actingAs($owner)->delete(route('projects.members.destroy', [$project, $owner]));

    $response->assertForbidden();
    expect($response->exception->getMessage())
        ->toBe('The project owner cannot be removed. Transfer ownership to another member first.');
    expect($project->hasMember($owner))->toBeTrue();
});

test('other members cannot remove a member', function () {
    $member = User::factory()->create();
    $colleague = User::factory()->create();
    $project = Project::factory()->hasAttached([$member, $colleague], [], 'members')->create();

    $response = $this->actingAs($member)->delete(route('projects.members.destroy', [$project, $colleague]));

    $response->assertForbidden();
    expect($project->hasMember($colleague))->toBeTrue();
});

test('non-members get a 404 when removing a member', function () {
    $user = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($user)->delete(route('projects.members.destroy', [$project, $member]));

    $response->assertNotFound();
    expect($project->hasMember($member))->toBeTrue();
});

test('removing someone who is not a member of the project gives a 404', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $outsider = User::factory()->create();
    Project::factory()->hasAttached($outsider, [], 'members')->create();

    $response = $this->actingAs($owner)->delete(route('projects.members.destroy', [$project, $outsider]));

    $response->assertNotFound();
});
