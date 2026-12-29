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

/** A selector for the part of a Status's column that holds its cards, and scrolls when they do not fit. */
function cardsSelector(Status $status): string
{
    return columnSelector($status).' [data-slot="kanban-column-content"]';
}

/** Titles for more Tasks than fit in a column. */
function manyTitles(): array
{
    return array_map(fn (int $number): string => "Task {$number}", range(1, 30));
}

/**
 * A script that drags a card by mouse to a height in a Status's column, holds it there until a condition is met, and drops it.
 * The card, the height and the condition are scripts.
 */
function dragCard(string $card, Status $to, string $height, string $holdUntil = 'true'): string
{
    $column = element(columnSelector($to));

    return <<<JS
        async () => {
            const card = {$card};
            const start = card.getBoundingClientRect();
            const end = {$column}.getBoundingClientRect();
            const from = { x: start.left + 20, y: start.top + 10 };
            const to = { x: end.left + end.width / 2, y: {$height} };
            const pause = (time) => new Promise((resolve) => setTimeout(resolve, time));
            const send = async (type, target, progress) => {
                target.dispatchEvent(new MouseEvent(type, {
                    bubbles: true,
                    cancelable: true,
                    button: 0,
                    clientX: from.x + (to.x - from.x) * progress,
                    clientY: from.y + (to.y - from.y) * progress,
                }));
                await pause(50);
            };

            await send('mousedown', card, 0);

            for (const progress of [0.25, 0.5, 0.75, 1, 1]) {
                await send('mousemove', document, progress);
            }

            for (let waited = 0; waited < 4000 && !({$holdUntil}); waited += 50) {
                await pause(50);
            }

            // Lets the board catch up with where the column has scrolled to.
            await pause(100);
            await send('mouseup', document, 1);
        }
        JS;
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

/** A script that pastes an image into an editor, while its upload is held up until `window.finishUpload()` is called. */
function pasteImageSlowly(string $editor): string
{
    return "() => {
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (...args) { if (args[0] instanceof FormData) { window.finishUpload = () => send.apply(this, args); } else { send.apply(this, args); } };
        const bytes = Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), (character) => character.charCodeAt(0));
        const clipboardData = new DataTransfer();
        clipboardData.items.add(new File([bytes], 'shed.png', { type: 'image/png' }));
        document.querySelector('{$editor}').dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
    }";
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

/** The URL of a tab of the settings of the Project that boardUrl() makes, as its Owner. */
function settingsUrl(string $tab = '', string $projectName = 'Optigo'): string
{
    return rtrim(boardUrl($projectName)."/settings/{$tab}", '/');
}

/** Open a settings page, once React has taken over the page the server rendered. Until then it ignores typing and clicks. */
function visitSettings(string $url, bool $onPhone = false): mixed
{
    return waitForReact($onPhone ? visitOnPhone($url) : visit($url), 'nav[aria-label="Project settings"]');
}

/** Wait until React has taken over an element of the page. */
function waitForReact(mixed $page, string $selector): mixed
{
    $page->script("() => new Promise((resolve) => {
        const check = () => Object.keys(document.querySelector('{$selector}') ?? {}).some((key) => key.startsWith('__react'))
            ? resolve(true)
            : setTimeout(check, 20);
        check();
    })");

    return $page;
}

/** Sign in as a Member who does not own the Project that boardUrl() makes. */
function actingAsMember(): User
{
    $member = User::factory()->create(['name' => 'Sam Taylor', 'email' => 'sam@example.com']);
    Project::query()->where('key', 'LONG')->sole()->members()->attach($member);
    test()->actingAs($member);

    return $member;
}

/** A selector for the open menu. */
const MENU = '[role="menu"]';

/** A selector for the "…" button of a row of the table. */
function actionsFor(string $name): string
{
    return "button[aria-label=\"Actions for {$name}\"]";
}

/** A selector for an item of the open menu. */
function menuItem(string $label): string
{
    return MENU." [role=\"menuitem\"]:has-text(\"{$label}\")";
}

/** A script that lists the rows of the table, each as its text on one line. */
const ROWS = "Array.from(document.querySelectorAll('main tbody tr')).map((row) => row.innerText.replace(/\\s+/g, ' ').trim()).join('|')";

/** A script that works out the contrast between two CSS colours, whatever notation they are in. */
function contrastBetween(string $first, string $second): string
{
    return "(() => {
        const luminance = (color) => {
            const context = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            context.fillStyle = color;
            context.fillRect(0, 0, 1, 1);
            const [r, g, b] = [...context.getImageData(0, 0, 1, 1).data].slice(0, 3)
                .map((part) => part / 255)
                .map((part) => part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4);
            return 0.2126 * r + 0.7152 * g + 0.0722 * b;
        };
        const [dark, light] = [luminance({$first}), luminance({$second})].sort((a, b) => a - b);
        return (light + 0.05) / (dark + 0.05);
    })()";
}

/** A selector for the settings tab that is open. */
const CURRENT_TAB = 'nav[aria-label="Project settings"] a[aria-current="page"]';

/** Switch the page to the light or dark theme, and wait for its colours to settle. */
function useScheme(mixed $page, string $scheme): void
{
    $page->script("() => document.documentElement.classList.toggle('dark', '{$scheme}' === 'dark')");
    $page->wait(0.4);
}

/**
 * Get the app's settings as they would be read with only these environment variables set.
 *
 * @param  array<string, string>  $environment
 * @return array<string, mixed>
 */
function appConfigWith(array $environment): array
{
    $original = $_SERVER;

    try {
        $_SERVER = [...$_SERVER, 'APP_KEY' => '', 'APP_SECRET_SEED' => '', 'APP_PREVIOUS_KEYS' => '', ...$environment];

        return require config_path('app.php');
    } finally {
        $_SERVER = $original;
    }
}
