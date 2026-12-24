<?php

use App\Models\Project;
use App\Models\User;

test('guests are redirected to the login page', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->put(route('projects.owner.update', $project), ['owner_id' => $member->id]);

    $response->assertRedirect(route('login'));
    expect($project->fresh()->owner_id)->not->toBe($member->id);
});

test('the owner transfers ownership to a member and stays a member', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($owner)->put(route('projects.owner.update', $project), [
        'owner_id' => $member->id,
    ]);

    $response->assertRedirect(route('projects.members.index', $project));
    expect($project->fresh()->owner_id)->toBe($member->id);
    expect($project->hasMember($owner))->toBeTrue();
});

test('the previous owner can leave once ownership has been transferred', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    $this->actingAs($owner)->put(route('projects.owner.update', $project), ['owner_id' => $member->id]);

    $response = $this->actingAs($owner)->delete(route('projects.membership.destroy', $project));

    $response->assertRedirect(route('home'));
    expect($project->hasMember($owner))->toBeFalse();
});

test('ownership can only be transferred to another current member', function (Closure $newOwner, string $message) {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();

    $response = $this->actingAs($owner)->put(route('projects.owner.update', $project), [
        'owner_id' => $newOwner($owner),
    ]);

    $response->assertInvalid(['owner_id' => $message]);
    expect($project->fresh()->owner_id)->toBe($owner->id);
})->with([
    'nobody chosen' => [fn (User $owner): ?int => null, 'Choose the member who should own the project.'],
    'a non-member' => [fn (User $owner): int => User::factory()->create()->id, 'Only a current member can own the project.'],
    'the owner themselves' => [fn (User $owner): int => $owner->id, 'You already own this project.'],
]);

test('other members cannot transfer ownership', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($member)->put(route('projects.owner.update', $project), [
        'owner_id' => $member->id,
    ]);

    $response->assertForbidden();
    expect($project->fresh()->owner_id)->not->toBe($member->id);
});

test('non-members get a 404 when transferring ownership', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->put(route('projects.owner.update', $project), [
        'owner_id' => $user->id,
    ]);

    $response->assertNotFound();
    expect($project->fresh()->owner_id)->not->toBe($user->id);
});
