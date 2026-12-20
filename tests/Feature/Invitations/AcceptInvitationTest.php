<?php

use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;

test('a signed-in user with the invited email accepts and lands on the board as a member', function () {
    $user = User::factory()->create(['email' => 'Grace@Example.com']);
    $project = Project::factory()->create();
    $invitation = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($user)->post(route('invitations.accept', $invitation->token));

    $response->assertRedirect(route('projects.show', $project));
    expect($project->hasMember($user))->toBeTrue();
    $this->assertModelMissing($invitation);
});

test('a signed-in user with a different email is refused', function () {
    $user = User::factory()->create(['email' => 'ada@example.com']);
    $project = Project::factory()->create();
    $invitation = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($user)->post(route('invitations.accept', $invitation->token));

    $response->assertForbidden();
    expect($response->exception->getMessage())
        ->toBe('This invitation was sent to grace@example.com, but you are signed in as ada@example.com.');
    expect($project->hasMember($user))->toBeFalse();
    $this->assertModelExists($invitation);
});

test('an expired invitation cannot be accepted', function () {
    $user = User::factory()->create(['email' => 'grace@example.com']);
    $project = Project::factory()->create();
    $invitation = Invitation::factory()->for($project)->expired()->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($user)->post(route('invitations.accept', $invitation->token));

    $response->assertGone();
    expect($project->hasMember($user))->toBeFalse();
});

test('a revoked invitation cannot be accepted', function () {
    $user = User::factory()->create(['email' => 'grace@example.com']);
    $project = Project::factory()->create();
    $invitation = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);
    $token = $invitation->token;
    $invitation->delete();

    $response = $this->actingAs($user)->post(route('invitations.accept', $token));

    $response->assertNotFound();
    expect($project->hasMember($user))->toBeFalse();
});

test('guests are redirected to the login page', function () {
    $invitation = Invitation::factory()->create();

    $response = $this->post(route('invitations.accept', $invitation->token));

    $response->assertRedirect(route('login'));
    $this->assertModelExists($invitation);
});
