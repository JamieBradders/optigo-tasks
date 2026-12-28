<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('a member uploads an image and gets back its url', function () {
    Storage::fake('local');
    Str::createRandomStringsUsing(fn (): string => 'screenshot');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('Screenshot 2026-12-20.png'),
    ]);

    $response->assertCreated()->assertExactJson(['url' => "/projects/{$project->id}/images/screenshot.png"]);
    Storage::disk('local')->assertExists("projects/{$project->id}/images/screenshot.png");
});

test('only png, jpeg, gif, webp and avif images can be uploaded', function (UploadedFile $file) {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.images.store', $project), [
        'image' => $file,
    ]);

    $response->assertInvalid(['image' => 'Images must be PNG, JPEG, GIF, WebP or AVIF files.']);
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
})->with([
    'a pdf' => fn (): UploadedFile => UploadedFile::fake()->create('notes.pdf', 12, 'application/pdf'),
    'an svg, which can carry scripts' => fn (): UploadedFile => UploadedFile::fake()->create('logo.svg', 1, 'image/svg+xml'),
    'a heic photo, which browsers cannot show' => fn (): UploadedFile => UploadedFile::fake()->create('photo.heic', 12, 'image/heic'),
]);

test('an image of exactly 10 MB can be uploaded', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('large.png')->size(10 * 1024),
    ]);

    $response->assertCreated();
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
});

test('an image larger than 10 MB is refused', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('huge.png')->size(10 * 1024 + 1),
    ]);

    $response->assertInvalid(['image' => 'Images may not be larger than 10 MB.']);
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('an image that cannot be saved gets a 500 and is reported', function () {
    Exceptions::fake();
    Storage::fake('local');
    Str::createRandomStringsUsing(fn (): string => 'screenshot');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    // A directory with the image's name stops the disk from writing the file.
    Storage::disk('local')->makeDirectory("projects/{$project->id}/images/screenshot.png");

    $response = $this->actingAs($user)->post(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('screenshot.png'),
    ]);

    $response->assertInternalServerError();
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'The image could not be saved.');
});

test('an upload without an image is refused', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();

    $response = $this->actingAs($user)->post(route('projects.images.store', $project));

    $response->assertInvalid(['image' => 'The image field is required.']);
});

test('non-members cannot upload images and get a 404', function () {
    Storage::fake('local');
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->post(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('screenshot.png'),
    ]);

    $response->assertNotFound();
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('guests are redirected to the login page', function () {
    Storage::fake('local');
    $project = Project::factory()->create();

    $response = $this->post(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('screenshot.png'),
    ]);

    $response->assertRedirect(route('login'));
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
});

test('image uploads are limited to 60 in 10 minutes, and get a 429 after that', function () {
    Storage::fake('local');
    $this->freezeTime();
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $this->actingAs($user);
    $upload = fn () => $this->postJson(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('screenshot.png'),
    ]);

    foreach (range(1, 60) as $number) {
        $upload()->assertCreated();
    }
    $response = $upload();

    $response->assertTooManyRequests();
    $response->assertJsonPath('errors.image', ['Too many attempts. Please try again in 10 minutes.']);
    expect(Storage::disk('local')->allFiles())->toHaveCount(60);

    $this->travel(10)->minutes();
    $upload()->assertCreated();
});

test("one member reaching the upload limit does not affect another's", function () {
    $this->freezeTime();
    Storage::fake('local');
    [$user, $otherUser] = User::factory(2)->create();
    $project = Project::factory()->hasAttached([$user, $otherUser], [], 'members')->create();

    $this->actingAs($user);
    foreach (range(1, 61) as $attempt) {
        $this->postJson(route('projects.images.store', $project));
    }
    $response = $this->actingAs($otherUser)->postJson(route('projects.images.store', $project), [
        'image' => UploadedFile::fake()->image('screenshot.png'),
    ]);

    $response->assertCreated();
});
