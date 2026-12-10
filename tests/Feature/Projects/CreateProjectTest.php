<?php

use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('projects.create'));

    $response->assertRedirect(route('login'));
});

test('the create screen welcomes users without projects', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('projects.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('projects/create')
        ->where('isFirstProject', true)
    );
});

test('the create screen does not welcome users who already have a project', function () {
    $user = User::factory()->create();
    Project::factory()->for($user, 'owner')->create();

    $response = $this->actingAs($user)->get(route('projects.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page->where('isFirstProject', false));
});

test('a user creates a project as its owner and first member', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('projects.store'), [
        'name' => 'Optigo',
        'key' => 'OPT',
    ]);

    $project = Project::sole();
    $response->assertRedirect(route('projects.show', $project));
    expect($project)
        ->name->toBe('Optigo')
        ->key->toBe('OPT')
        ->owner_id->toBe($user->id);
    expect($project->members()->pluck('users.id')->all())->toBe([$user->id]);
});

test('the key is stored in uppercase', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('projects.store'), [
        'name' => 'Optigo',
        'key' => ' opt ',
    ]);

    expect(Project::sole()->key)->toBe('OPT');
});

test('the name and key are required', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('projects.store'), []);

    $response->assertInvalid([
        'name' => 'The name field is required.',
        'key' => 'The key field is required.',
    ]);
    $this->assertDatabaseEmpty('projects');
});

test('the key must be 2 to 5 letters or numbers starting with a letter', function (string $key) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('projects.store'), [
        'name' => 'Optigo',
        'key' => $key,
    ]);

    $response->assertInvalid([
        'key' => 'The key must be 2 to 5 characters: a letter followed by letters or numbers.',
    ]);
    $this->assertDatabaseEmpty('projects');
})->with([
    'one character' => 'O',
    'six characters' => 'OPTIGO',
    'starting with a digit' => '1OPT',
    'containing a symbol' => 'OP-T',
]);

test('the key must not be used by another project', function () {
    $user = User::factory()->create();
    Project::factory()->create(['key' => 'OPT']);

    $response = $this->actingAs($user)->post(route('projects.store'), [
        'name' => 'Optigo',
        'key' => 'opt',
    ]);

    $response->assertInvalid(['key' => 'Another project already uses this key.']);
    expect(Project::count())->toBe(1);
});
