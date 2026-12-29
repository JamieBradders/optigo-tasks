<?php

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/** Get the version the app would read if its image had this in its VERSION file, or had no such file. */
function versionBuiltIntoImage(?string $contents): ?string
{
    $configFile = config_path('app.php');
    $originalPath = base_path();
    $imagePath = sys_get_temp_dir().'/optigo-tasks-'.Str::random();
    File::makeDirectory($imagePath);

    try {
        if ($contents !== null) {
            File::put($imagePath.'/VERSION', $contents);
        }

        app()->setBasePath($imagePath);

        return (require $configFile)['version'];
    } finally {
        app()->setBasePath($originalPath);
        File::deleteDirectory($imagePath);
    }
}

test('the about page shows the version of a release', function () {
    config(['app.version' => versionBuiltIntoImage("1.2.3\n")]);

    $response = $this->actingAs(User::factory()->create())->get(route('about.show'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('settings/about')
        ->where('version', '1.2.3'),
    );
});

test('the about page shows a development build when the version is not a release', function (?string $contents) {
    config(['app.version' => versionBuiltIntoImage($contents)]);

    $response = $this->actingAs(User::factory()->create())->get(route('about.show'));

    $response->assertOk()->assertInertia(fn (Assert $page) => $page->where('version', 'Development build'));
})->with(['built without a version' => "dev\n", 'empty' => '', 'run from source' => null]);

test('the version cannot be changed through the environment', function () {
    expect(appConfigWith(['APP_VERSION' => '9.9.9'])['version'])->toBeNull();
});

test('signed-out visitors are sent to the login page', function () {
    $this->get(route('about.show'))->assertRedirect(route('login'));
});

test('signed-out visitors are not sent the version', function () {
    config(['app.version' => '1.2.3']);

    $this->get(route('register'))->assertOk()->assertDontSee('1.2.3');
});

test('other settings pages are not sent the version', function () {
    config(['app.version' => '1.2.3']);

    $this->actingAs(User::factory()->create())->get(route('appearance.edit'))->assertOk()->assertDontSee('1.2.3');
});
