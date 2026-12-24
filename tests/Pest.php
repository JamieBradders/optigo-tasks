<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/** A selector for the open dialog. */
const DIALOG = '[role="dialog"]';

/** A selector for the open dialog's footer. */
const DIALOG_FOOTER = DIALOG.' [data-slot="dialog-footer"]';

/** A selector for the header's button that opens the new Task dialog. */
const NEW_TASK = 'header button[aria-keyshortcuts="C"]';

/** The button fixed to the bottom of a phone's screen that opens the new Task dialog. */
const PHONE_NEW_TASK = 'main > [data-slot="phone-actions"] button';

/** A selector for the row of pills that chooses which Status a phone shows. */
const PILLS = '[role="group"][aria-label="Status"]';

/** Sign in as the Owner of two Projects, and return the URL of the first one's board. */
function boardUrl(string $projectName = 'Optigo'): string
{
    $user = User::factory()->create(['name' => 'Jo Bloggs']);
    $project = Project::factory()->for($user, 'owner')->create(['name' => $projectName, 'key' => 'LONG']);
    Project::factory()->for($user, 'owner')->create(['name' => 'Garden', 'key' => 'GAR']);

    test()->actingAs($user);

    return route('projects.show', $project);
}

/** A script that finds the first element matching a selector. */
function element(string $selector): string
{
    return "document.querySelector('{$selector}')";
}

/** A script that measures one side or dimension of the first element matching a selector. */
function measure(string $selector, string $dimension): string
{
    return element($selector).".getBoundingClientRect().{$dimension}";
}

/** A script that reads one of the first matching element's computed styles. */
function styleOf(string $selector, string $property): string
{
    return 'getComputedStyle('.element($selector).").{$property}";
}

/** A selector for a Status's column, which is the area that accepts a dropped card. */
function columnSelector(Status $status): string
{
    return "[data-slot=\"kanban-column\"][data-value=\"{$status->value}\"]";
}

/** Add a Task to a board made by boardUrl(), and return it. */
function dialogTask(array $attributes = []): Task
{
    boardUrl();

    return Task::factory()
        ->for(Project::query()->where('key', 'LONG')->sole())
        ->create(['title' => 'Paint the shed', 'status' => Status::Todo, ...$attributes]);
}

/** The URL that opens a Task's dialog directly. */
function dialogUrl(Task $task): string
{
    return route('projects.tasks.show', [$task->project, $task]);
}

/** A script that presses a key wherever focus is. */
function pressKey(string $key): string
{
    return "() => { document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: '{$key}', bubbles: true, cancelable: true })); }";
}

/** Add Tasks to a column of the board that boardUrl() made, in the order given from the top. */
function addTasks(Status $status, string ...$titles): void
{
    $project = Project::query()->where('key', 'LONG')->sole();

    foreach ($titles as $position => $title) {
        Task::factory()->for($project)->create(['title' => $title, 'status' => $status, 'position' => $position]);
    }
}

/** A script that lists the titles in a Status's column, from the top. */
function titlesIn(Status $status): string
{
    return "Array.from(document.querySelectorAll('".columnSelector($status)." [data-slot=\"card\"] a')).map((title) => title.innerText).join()";
}

/** Open a page on a phone with a touch screen, 390px wide unless told otherwise. */
function visitOnPhone(string $url, int $width = 390): mixed
{
    return visit($url)->on()->mobile()->resize($width, 844);
}

/** A selector for the pill that shows a Status's cards. */
function pillSelector(Status $status): string
{
    return PILLS." button[data-value=\"{$status->value}\"]";
}
