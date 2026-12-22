<?php

use App\Enums\CategoryColor;
use App\Models\Category;
use App\Models\Invitation;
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
        ->where('can', ['update' => true, 'delete' => true, 'manageMembers' => true, 'leave' => false])
    );
});

test('other members see the settings without the owner actions', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($member)->get(route('projects.edit', $project));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('projects/settings')
        ->where('can', ['update' => false, 'delete' => false, 'manageMembers' => false, 'leave' => true])
    );
});

test('the settings list the members, owner first, and the invitations with their expiry and link', function () {
    $owner = User::factory()->create(['name' => 'Zoe', 'email' => 'zoe@example.com']);
    $member = User::factory()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    $this->travelTo('2026-12-01 09:00:00');
    $expired = Invitation::factory()->for($project)->create(['email' => 'linus@example.com']);
    $this->travelTo('2026-12-20 10:00:00');
    $pending = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($owner)->get(route('projects.edit', $project));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('members', [
            ['id' => $owner->id, 'name' => 'Zoe', 'email' => 'zoe@example.com', 'is_owner' => true],
            ['id' => $member->id, 'name' => 'Ada', 'email' => 'ada@example.com', 'is_owner' => false],
        ])
        ->where('invitations', [
            [
                'id' => $pending->id,
                'email' => 'grace@example.com',
                'expires_at' => '2026-12-27T10:00:00+00:00',
                'expires_on' => '27 Dec 2026',
                'is_expired' => false,
                'url' => route('invitations.show', $pending->token),
            ],
            [
                'id' => $expired->id,
                'email' => 'linus@example.com',
                'expires_at' => '2026-12-08T09:00:00+00:00',
                'expires_on' => '8 Dec 2026',
                'is_expired' => true,
                'url' => route('invitations.show', $expired->token),
            ],
        ])
    );
});

test('other members see the invitations without their links', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($member)->get(route('projects.edit', $project));

    $response->assertInertia(fn (Assert $page) => $page
        ->has('invitations', 1)
        ->where('invitations.0.email', 'grace@example.com')
        ->where('invitations.0.url', null)
    );
});

test('the settings list the project\'s categories by name and the palette to colour them from', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $urgent = Category::factory()->for($project)->create(['name' => 'Urgent', 'color' => CategoryColor::Red]);
    $bug = Category::factory()->for($project)->create(['name' => 'Bug', 'color' => CategoryColor::Amber]);
    Category::factory()->create(['name' => 'Elsewhere']);

    $response = $this->actingAs($member)->get(route('projects.edit', $project));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('categories', [
            ['id' => $bug->id, 'name' => 'Bug', 'color' => 'amber'],
            ['id' => $urgent->id, 'name' => 'Urgent', 'color' => 'red'],
        ])
        ->has('categoryColors', 10)
        ->where('categoryColors.0', ['value' => 'red', 'label' => 'Red'])
        ->where('nextCategoryColor', 'green')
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
