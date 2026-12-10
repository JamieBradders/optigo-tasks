<?php

use App\Models\Project;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create(['name' => 'Optigo']);

    $response = $this->delete(route('projects.destroy', $project), ['name' => 'Optigo']);

    $response->assertRedirect(route('login'));
    $this->assertModelExists($project);
});

test('the owner deletes the project by typing its exact name', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create(['name' => 'Optigo']);

    $response = $this->actingAs($owner)->delete(route('projects.destroy', $project), [
        'name' => 'Optigo',
    ]);

    $response->assertRedirect(route('home'));
    $this->assertModelMissing($project);
    $this->assertDatabaseMissing('project_user', ['project_id' => $project->id]);
});

test('after deleting a project the owner lands on another of their projects', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Optigo']);
    $otherProject = Project::factory()->for($owner, 'owner')->create();
    $owner->lastVisitedProject()->associate($project)->save();

    $response = $this->actingAs($owner)
        ->followingRedirects()
        ->delete(route('projects.destroy', $project), ['name' => 'Optigo']);

    $response->assertOk();
    expect($owner->fresh()->last_visited_project_id)->toBe($otherProject->id);
});

test('after deleting their only project the owner is asked to create one', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Optigo']);

    $response = $this->actingAs($owner)
        ->followingRedirects()
        ->delete(route('projects.destroy', $project), ['name' => 'Optigo']);

    $response->assertInertia(fn (Assert $page) => $page->component('projects/create'));
});

test('the project is kept unless its exact name is typed', function (string $confirmation, string $message) {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create(['name' => 'Optigo']);

    $response = $this->actingAs($owner)->delete(route('projects.destroy', $project), [
        'name' => $confirmation,
    ]);

    $response->assertInvalid(['name' => $message]);
    $this->assertModelExists($project);
})->with([
    'nothing typed' => ['', 'Type the project name to confirm.'],
    'different case' => ['optigo', 'Type the project name exactly as shown to confirm.'],
    'partial name' => ['Opti', 'Type the project name exactly as shown to confirm.'],
]);

test('other members cannot delete the project', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create(['name' => 'Optigo']);

    $response = $this->actingAs($member)->delete(route('projects.destroy', $project), [
        'name' => 'Optigo',
    ]);

    $response->assertForbidden();
    $this->assertModelExists($project);
});

test('non-members get a 404 when deleting the project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create(['name' => 'Optigo']);

    $response = $this->actingAs($user)->delete(route('projects.destroy', $project), [
        'name' => 'Optigo',
    ]);

    $response->assertNotFound();
    $this->assertModelExists($project);
});
