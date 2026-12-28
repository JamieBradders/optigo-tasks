<?php

use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;

test('a visitor registers through an invitation while public registration is closed and joins the project', function () {
    config(['optigo.open_registration' => false]);
    $project = Project::factory()->create();
    $invitation = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);
    expect(User::registrationIsOpen())->toBeFalse();

    $response = $this->post(route('invitations.register', $invitation->token), [
        'name' => 'Grace Hopper',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertRedirect(route('projects.show', $project));
    $user = User::query()->where('email', 'grace@example.com')->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Grace Hopper');
    expect($project->hasMember($user))->toBeTrue();
    $this->assertModelMissing($invitation);
});

test('the new account always uses the email the invitation was sent to', function () {
    $project = Project::factory()->create();
    $invitation = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);

    $this->post(route('invitations.register', $invitation->token), [
        'name' => 'Grace Hopper',
        'email' => 'someone-else@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    expect(User::query()->where('email', 'someone-else@example.com')->exists())->toBeFalse();
    expect($project->members()->where('email', 'grace@example.com')->exists())->toBeTrue();
});

test('registering is refused when the invited email already has an account', function () {
    User::factory()->create(['email' => 'Grace@example.com']);
    $invitation = Invitation::factory()->create(['email' => 'grace@example.com']);

    $response = $this->post(route('invitations.register', $invitation->token), [
        'name' => 'Grace Hopper',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertInvalid(['email' => 'An account with this email already exists. Log in to accept the invitation.']);
    $this->assertGuest();
    $this->assertModelExists($invitation);
});

test('a name and a confirmed password are required', function () {
    $invitation = Invitation::factory()->create();

    $response = $this->post(route('invitations.register', $invitation->token), []);

    $response->assertInvalid([
        'name' => 'The name field is required.',
        'password' => 'The password field is required.',
    ]);
    $this->assertGuest();
    $this->assertModelExists($invitation);
});

test('registering through an expired invitation is refused', function () {
    $invitation = Invitation::factory()->expired()->create(['email' => 'grace@example.com']);

    $response = $this->post(route('invitations.register', $invitation->token), [
        'name' => 'Grace Hopper',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertGone();
    $this->assertGuest();
    expect(User::query()->where('email', 'grace@example.com')->exists())->toBeFalse();
});

test('registering through a revoked invitation is refused', function () {
    $invitation = Invitation::factory()->create(['email' => 'grace@example.com']);
    $token = $invitation->token;
    $invitation->delete();

    $response = $this->post(route('invitations.register', $token), [
        'name' => 'Grace Hopper',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertNotFound();
    $this->assertGuest();
    expect(User::query()->where('email', 'grace@example.com')->exists())->toBeFalse();
});

test('sign-ups are limited to 10 a minute from one ip address', function () {
    $this->freezeTime();
    $invitation = Invitation::factory()->create(['email' => 'grace@example.com']);
    $url = route('invitations.register', $invitation->token);
    $details = ['name' => 'Grace Hopper', 'password' => 'password', 'password_confirmation' => 'password'];

    foreach (range(1, 10) as $attempt) {
        $this->post($url)->assertInvalid('name');
    }
    $response = $this->from($invitation->url())->post($url, $details);

    $response->assertRedirect($invitation->url());
    $response->assertInvalid(['email' => 'Too many attempts. Please try again in 1 minute.']);
    $this->assertGuest();
    $this->assertModelExists($invitation);

    $this->travel(1)->minutes();
    $this->post($url, $details)->assertValid();
    $this->assertAuthenticated();
});

test('sign-ups from another ip address are not affected by the limit', function () {
    $this->freezeTime();
    $invitation = Invitation::factory()->create();
    $url = route('invitations.register', $invitation->token);

    foreach (range(1, 11) as $attempt) {
        $this->post($url);
    }
    $response = $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post($url, [
        'name' => 'Grace Hopper',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertValid();
    $this->assertAuthenticated();
});
