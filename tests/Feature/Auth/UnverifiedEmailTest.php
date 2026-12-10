<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

test('users with an unverified email can use the app', function () {
    $user = User::factory()->unverified()->create();
    $project = Project::factory()->for($user, 'owner')->create();

    $this->actingAs($user)->get(route('projects.show', $project))->assertOk();
    $this->actingAs($user)->get(route('appearance.edit'))->assertOk();
});

test('registering does not send a verification email', function () {
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    Notification::assertNothingSent();
});
