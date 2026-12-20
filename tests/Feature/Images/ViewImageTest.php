<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('a member views an image uploaded to the project', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $image = UploadedFile::fake()->image('screenshot.png');
    Storage::disk('local')->putFileAs("projects/{$project->id}/images", $image, 'screenshot.png');

    $response = $this->actingAs($user)->get("/projects/{$project->id}/images/screenshot.png");

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Cache-Control', 'immutable, max-age=31536000, private')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertStreamedContent($image->getContent());
});

test('non-members cannot view the project\'s images and get a 404', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->create();
    Storage::disk('local')->putFileAs("projects/{$project->id}/images", UploadedFile::fake()->image('screenshot.png'), 'screenshot.png');

    $response = $this->actingAs($user)->get("/projects/{$project->id}/images/screenshot.png");

    $response->assertNotFound();
});

test('an image cannot be viewed through another project', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $otherProject = Project::factory()->create();
    Storage::disk('local')->putFileAs("projects/{$otherProject->id}/images", UploadedFile::fake()->image('screenshot.png'), 'screenshot.png');

    $response = $this->actingAs($user)->get("/projects/{$project->id}/images/screenshot.png");

    $response->assertNotFound();
});

test('an image that does not exist is a 404', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->get("/projects/{$project->id}/images/missing.png");

    $response->assertNotFound();
});

test('guests are redirected to the login page', function () {
    Storage::fake('local');
    $project = Project::factory()->create();
    Storage::disk('local')->putFileAs("projects/{$project->id}/images", UploadedFile::fake()->image('screenshot.png'), 'screenshot.png');

    $response = $this->get("/projects/{$project->id}/images/screenshot.png");

    $response->assertRedirect(route('login'));
});
