<?php

use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();

    $response = $this->get(route('projects.edit', $project));

    $response->assertRedirect(route('login'));
});

test('guests cannot update the project', function () {
    $project = Project::factory()->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->patch(route('projects.update', $project), [
        'name' => 'Renamed',
        'key' => 'NEW',
    ]);

    $response->assertRedirect(route('login'));
    expect($project->fresh()->name)->toBe('Optigo');
});

test('the owner sees the settings with every owner action available', function () {
    $owner = User::factory()->create(['name' => 'Ada']);
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->actingAs($owner)->get(route('projects.edit', $project));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('projects/settings')
        ->where('project', ['id' => $project->id, 'name' => 'Optigo', 'key' => 'OPT'])
        ->where('owner', ['id' => $owner->id, 'name' => 'Ada'])
        ->where('can', ['update' => true, 'delete' => true])
    );
});

test('other members see the settings without the owner actions', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($member)->get(route('projects.edit', $project));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('projects/settings')
        ->where('can', ['update' => false, 'delete' => false])
    );
});

test('non-members get a 404 for the settings', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->get(route('projects.edit', $project));

    $response->assertNotFound();
});

test('the owner can rename the project', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->actingAs($owner)->patch(route('projects.update', $project), [
        'name' => 'Optigo App',
        'key' => 'OPT',
    ]);

    $response->assertRedirect(route('projects.edit', $project));
    expect($project->fresh())
        ->name->toBe('Optigo App')
        ->key->toBe('OPT');
});

test('the owner can change the key, which is stored in uppercase', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->actingAs($owner)->patch(route('projects.update', $project), [
        'name' => 'Optigo',
        'key' => ' app ',
    ]);

    $response->assertRedirect('/projects/APP/settings');
    expect($project->fresh()->key)->toBe('APP');
});

test('a changed key must still be 2 to 5 letters or numbers starting with a letter', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['key' => 'OPT']);

    $response = $this->actingAs($owner)->patch(route('projects.update', $project), [
        'name' => 'Optigo',
        'key' => '1OPT',
    ]);

    $response->assertInvalid([
        'key' => 'The key must be 2 to 5 characters: a letter followed by letters or numbers.',
    ]);
    expect($project->fresh()->key)->toBe('OPT');
});

test('a changed key must not be used by another project', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['key' => 'OPT']);
    Project::factory()->create(['key' => 'APP']);

    $response = $this->actingAs($owner)->patch(route('projects.update', $project), [
        'name' => 'Optigo',
        'key' => 'app',
    ]);

    $response->assertInvalid(['key' => 'Another project already uses this key.']);
    expect($project->fresh()->key)->toBe('OPT');
});

test('the name is required', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->actingAs($owner)->patch(route('projects.update', $project), [
        'name' => '',
        'key' => 'OPT',
    ]);

    $response->assertInvalid(['name' => 'The name field is required.']);
    expect($project->fresh()->name)->toBe('Optigo');
});

test('other members cannot rename the project or change its key', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->actingAs($member)->patch(route('projects.update', $project), [
        'name' => 'Renamed',
        'key' => 'NEW',
    ]);

    $response->assertForbidden();
    expect($project->fresh())
        ->name->toBe('Optigo')
        ->key->toBe('OPT');
});

test('non-members get a 404 when updating the project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['name' => 'Optigo', 'key' => 'OPT']);

    $response = $this->actingAs($user)->patch(route('projects.update', $project), [
        'name' => 'Renamed',
        'key' => 'NEW',
    ]);

    $response->assertNotFound();
    expect($project->fresh()->name)->toBe('Optigo');
});
