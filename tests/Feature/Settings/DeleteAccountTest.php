<?php

use App\Models\Comment;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->delete(route('profile.destroy'), ['password' => 'password']);

    $response->assertRedirect(route('login'));
});

test('deleting an account is blocked while the user owns projects with other members, and the message names them', function () {
    $user = User::factory()->create();
    $colleague = User::factory()->create();
    $sharedProjects = Project::factory()
        ->for($user, 'owner')
        ->hasAttached($colleague, [], 'members')
        ->forEachSequence(['name' => 'Website'], ['name' => 'Apollo'])
        ->create();
    $soleMemberProject = Project::factory()->for($user, 'owner')->create(['name' => 'Private notes']);

    $response = $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

    $response->assertInvalid([
        'projects' => 'You own projects that have other members: Apollo, Website. Transfer ownership of them before deleting your account.',
    ]);
    $this->assertAuthenticatedAs($user);
    $this->assertModelExists($user);
    $sharedProjects->each(fn (Project $project) => $this->assertModelExists($project));
    $this->assertModelExists($soleMemberProject);
});

test('projects where the user is the only member are deleted with the account, along with their tasks and invitations', function () {
    $user = User::factory()->create();
    $project = Project::factory()->for($user, 'owner')->create();
    $task = Task::factory()->for($project)->for($user, 'creator')->create();
    $invitation = Invitation::factory()->for($project)->create();
    $user->lastVisitedProject()->associate($project)->save();

    $response = $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

    $response->assertSessionHasNoErrors()->assertRedirect(route('home'));
    $this->assertGuest();
    $this->assertModelMissing($user);
    $this->assertModelMissing($project);
    $this->assertModelMissing($task);
    $this->assertModelMissing($invitation);
});

test('in projects owned by others, the tasks and comments of a deleted user stay without their name, and they are unassigned', function () {
    $user = User::factory()->create();
    $colleague = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->for($colleague, 'owner')->hasAttached($user, [], 'members')->create();
    $task = Task::factory()
        ->for($project)
        ->for($user, 'creator')
        ->hasAttached([$user, $colleague], [], 'assignees')
        ->create(['title' => 'Write the release notes']);
    Comment::factory()->for($task)->for($user, 'author')->create(['body' => 'Ready for review.']);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('home'));

    $this->assertModelMissing($user);
    $this->actingAs($colleague)
        ->get(route('projects.tasks.show', [$project, $task]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('task.title', 'Write the release notes')
            ->where('task.creator', null)
            ->has('task.assignees', 1)
            ->where('task.assignees.0.name', 'Ada Lovelace')
            ->has('comments', 1)
            ->where('comments.0.body', 'Ready for review.')
            ->where('comments.0.author', null)
        );
});
