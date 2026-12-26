<?php

use App\Models\Project;
use App\Models\User;

test('on a new install, visitors are sent to sign up', function () {
    $response = $this->get(route('home'));

    $response->assertRedirect(route('register'));
});

test('once someone has an account, visitors are sent to log in', function (bool $registrationIsOpen) {
    config(['optigo.open_registration' => $registrationIsOpen]);
    User::factory()->create();

    $response = $this->get(route('home'));

    $response->assertRedirect(route('login'));
})->with(['by invitation only' => false, 'with open registration' => true]);

test('users without projects are sent to create their first project', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertRedirect(route('projects.create'));
});

test('users land on the board of the project they visited last', function () {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create(['name' => 'Alpha']);
    $lastVisitedProject = Project::factory()->for($user, 'owner')->create(['name' => 'Beta']);
    $user->lastVisitedProject()->associate($lastVisitedProject)->save();

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertRedirect(route('projects.show', $lastVisitedProject));
});

test('users land on another of their projects when the last-visited project was deleted', function () {
    $user = User::factory()->create();
    $remainingProject = Project::factory()->for($user, 'owner')->create();
    $deletedProject = Project::factory()->for($user, 'owner')->create();
    $user->lastVisitedProject()->associate($deletedProject)->save();

    $deletedProject->delete();

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertRedirect(route('projects.show', $remainingProject));
});

test('users land on another of their projects when they are no longer a member of the last-visited project', function () {
    $user = User::factory()->create();
    $memberProject = Project::factory()->for($user, 'owner')->create();
    $formerProject = Project::factory()->hasAttached($user, [], 'members')->create();
    $user->lastVisitedProject()->associate($formerProject)->save();

    $formerProject->members()->detach($user);

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertRedirect(route('projects.show', $memberProject));
});

test('users who left every project are sent to create a project', function () {
    $user = User::factory()->create();
    $formerProject = Project::factory()->hasAttached($user, [], 'members')->create();
    $user->lastVisitedProject()->associate($formerProject)->save();

    $formerProject->members()->detach($user);

    $response = $this->actingAs($user)->get(route('home'));

    $response->assertRedirect(route('projects.create'));
});
