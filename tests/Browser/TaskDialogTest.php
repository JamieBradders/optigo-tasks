<?php

use App\Enums\CategoryColor;
use App\Enums\Status;
use App\Models\Category;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

const DIALOG = '[role="dialog"]';
const DIALOG_FOOTER = '[role="dialog"] [data-slot="dialog-footer"]';
const STATUS_OPTIONS = 'Array.from(document.querySelectorAll("[role=option]"))';
const ACTIVE_TEXT = 'document.activeElement.innerText';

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

/** A script that clicks the dialog footer's button with this name, a number of times in a row. */
function clickInFooter(string $name, int $times = 1): string
{
    return "() => { const button = Array.from(document.querySelectorAll('".DIALOG_FOOTER." button')).find((button) => button.innerText.trim() === '{$name}'); for (let i = 0; i < {$times}; i++) button.click(); }";
}

/** A script that lists the names of the dialog footer's buttons. */
function footerButtons(): string
{
    return "Array.from(document.querySelectorAll('".DIALOG_FOOTER." button')).map((button) => button.innerText.trim()).join()";
}

test('closing the dialog returns focus to the card that opened it', function () {
    $task = dialogTask();
    $page = visit(route('projects.show', $task->project));

    $page->click('[data-slot="card"] a');
    $page->assertScript(element(DIALOG).' !== null');
    $page->script(pressKey('Escape'));

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript('document.activeElement === '.element('[data-slot="card"] a'));
});

test('closing the dialog returns focus to the card after its status has changed', function () {
    $task = dialogTask();
    $page = visit(route('projects.show', $task->project));

    $page->click('[data-slot="card"] a');
    $page->click('#task-status');
    $page->click('[role="option"]:last-child');
    $page->assertScript(element(columnSelector(Status::Done).' [data-slot="card"]').' !== null');
    $page->assertScript(element('[role="listbox"]').' === null');
    $page->script(pressKey('Escape'));

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript('document.activeElement === '.element(columnSelector(Status::Done).' [data-slot="card"] a'));
});

test('closing a task opened from its own URL goes to the board', function () {
    $task = dialogTask();
    $page = visit(dialogUrl($task));

    $page->assertScript(element(DIALOG).' !== null');
    $page->script(pressKey('Escape'));

    $page->assertScript(element(DIALOG).' === null');
    $page->assertPathIs(route('projects.show', $task->project, absolute: false));
    $page->assertNoJavaScriptErrors();
});

test('escape undoes an unsaved title before it closes the dialog', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->fill('#task-title', 'Paint the fence');
    $page->script(pressKey('Escape'));

    $page->assertValue('#task-title', 'Paint the shed');
    $page->assertScript(element(DIALOG).' !== null');
});

test('deleting a task is confirmed in the footer, with focus on "Keep it"', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->script(clickInFooter('Delete task'));

    $page->assertScript(element(DIALOG_FOOTER).'.innerText.includes(\'Delete this task? You can’t undo this.\')');
    $page->assertScript(element(DIALOG_FOOTER).'.innerText.includes(\'Created by\')', false);
    $page->assertScript(footerButtons(), 'Keep it,Delete task');
    $page->assertScript(ACTIVE_TEXT, 'Keep it');
    $page->assertScript('document.getElementById(document.activeElement.getAttribute(\'aria-describedby\')).innerText', 'Delete this task? You can’t undo this.');
});

test('"Keep it" and escape bring the footer back, with focus on "Delete task"', function (string $script) {
    $page = visit(dialogUrl(dialogTask()));

    $page->script(clickInFooter('Delete task'));
    $page->assertScript(ACTIVE_TEXT, 'Keep it');
    $page->script($script);

    $page->assertScript(footerButtons(), 'Delete task');
    $page->assertScript(ACTIVE_TEXT.'.trim()', 'Delete task');
    $page->assertScript(element(DIALOG_FOOTER).'.innerText.includes(\'Created by\')');
})->with([
    'Keep it' => fn (): string => clickInFooter('Keep it'),
    'escape' => fn (): string => pressKey('Escape'),
]);

test('escape while confirming a delete does not also throw away a title being edited', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->script(clickInFooter('Delete task'));
    $page->fill('#task-title', 'Paint the fence');
    $page->script("() => { document.querySelector('#task-title').focus(); }");
    $page->script(pressKey('Escape'));

    $page->assertScript(footerButtons(), 'Delete task');
    $page->assertValue('#task-title', 'Paint the fence');
});

test('confirming deletes the task once, however often it is pressed', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->script(clickInFooter('Delete task'));
    $page->assertScript(ACTIVE_TEXT, 'Keep it');
    $page->script(clickInFooter('Delete task', times: 2));

    $page->assertSee('Task deleted.');
    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(element('[data-slot="card"]').' === null');
    // A second request would find no Task, and report that it failed.
    $page->assertDontSee('The task could not be deleted.');
});

test('the dialog stays open while the task is being deleted, so closing it does not cancel the delete', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->script(clickInFooter('Delete task'));
    $page->assertScript(ACTIVE_TEXT, 'Keep it');
    $page->script("() => { const close = document.querySelector('[role=\"dialog\"] > button:last-child'); (".clickInFooter('Delete task').')(); close.click(); }');

    $page->assertSee('Task deleted.');
    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(element('[data-slot="card"]').' === null');
});

test('a delete that fails says so, and brings the footer back with focus on "Delete task"', function () {
    $task = dialogTask();
    $page = visit(dialogUrl($task));
    // The page only loads once something is asked of it.
    $page->assertScript(element(DIALOG).' !== null');
    $task->delete();

    $page->script(clickInFooter('Delete task'));
    $page->assertScript(ACTIVE_TEXT, 'Keep it');
    $page->script(clickInFooter('Delete task'));

    $page->assertSee('The task could not be deleted. Please try again.');
    $page->assertScript(footerButtons(), 'Delete task');
    $page->assertScript(ACTIVE_TEXT.'.trim()', 'Delete task');
});

test('the dialog is 720px wide, 72px from the top, on a warm grey background', function () {
    $page = visit(dialogUrl(dialogTask()))->resize(1440, 900);

    $page->assertScript(element(DIALOG).'.offsetWidth', 720);
    $page->assertScript('Math.round('.measure(DIALOG, 'top').')', 72);
    $page->assertScript(styleOf(DIALOG, 'borderRadius'), '12px');
    $page->assertScript(styleOf(DIALOG, 'borderTopWidth'), '0px');
    $page->assertScript(styleOf(DIALOG, 'boxShadow').".includes('0px 24px 60px -12px')");
    $page->assertScript(styleOf('[data-slot="dialog-overlay"]', 'backgroundColor'), 'rgba(28, 28, 26, 0.42)');
});

test('the dialog keeps a margin on both sides when the window is about as wide as it is', function () {
    $page = visit(dialogUrl(dialogTask()))->resize(700, 900);

    $page->assertScript(measure(DIALOG, 'left').' >= 16 && '.measure(DIALOG, 'right').' <= 684');
});

test('the other dialogs take the new background, radius and shadow', function () {
    $task = dialogTask();
    $page = visit(route('projects.show', $task->project));

    $page->click('header button[aria-keyshortcuts="C"]');

    $page->assertScript(styleOf(DIALOG, 'borderRadius'), '12px');
    $page->assertScript(styleOf(DIALOG, 'boxShadow').".includes('0px 24px 60px -12px')");
    $page->assertScript(styleOf('[data-slot="dialog-overlay"]', 'backgroundColor'), 'rgba(28, 28, 26, 0.42)');
});

test('the dialog starts with the project and task identifier, then a large title', function () {
    $page = visit(dialogUrl(dialogTask()));
    $breadcrumb = DIALOG.' [data-slot="dialog-title"]';

    $page->assertScript(element($breadcrumb).".innerText.replace(/\\s+/g, ' ').trim()", 'Optigo / LONG-1');
    $page->assertScript(styleOf($breadcrumb, 'fontFamily').".includes('Inter')");
    $page->assertScript(styleOf(DIALOG.' [data-slot="dialog-header"]', 'borderBottomWidth'), '0px');
    $page->assertScript(styleOf('#task-title', 'fontSize'), '28px');
    $page->assertScript(styleOf('#task-title', 'fontWeight'), '700');
});

test('a long task scrolls inside the dialog, so the footer stays in view', function () {
    $page = visit(dialogUrl(dialogTask(['description' => str_repeat("A long paragraph.\n\n", 60)])))->resize(1440, 700);

    $page->assertScript(measure(DIALOG_FOOTER, 'bottom').' <= 700');
    $page->assertScript('Math.round('.measure(DIALOG, 'top').')', 72);
});

test('the title saves when enter is pressed', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->fill('#task-title', 'Paint the fence');
    $page->script(pressKey('Enter'));

    $page->assertScript(element('[data-slot="card"] a').'.innerText', 'Paint the fence');
    $page->wait(0.5)->refresh();
    $page->assertValue('#task-title', 'Paint the fence');
});

test('the title saves when focus leaves it', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->fill('#task-title', 'Paint the fence');
    $page->script("() => { document.querySelector('#task-title').focus(); document.querySelector('#task-status').focus(); }");

    $page->assertScript(element('[data-slot="card"] a').'.innerText', 'Paint the fence');
});

test('the footer says who created the task, across from the delete button', function () {
    $creator = User::factory()->create(['name' => 'Ann Lee']);
    $page = visit(dialogUrl(dialogTask(['creator_id' => $creator->id])));

    $page->assertScript(element(DIALOG_FOOTER.' p').".innerText.startsWith('Created by Ann Lee, ')");
    $page->assertScript(measure(DIALOG_FOOTER.' p', 'right').' < '.measure(DIALOG_FOOTER.' button', 'left'));
});

test('each property is a plain value that tints on hover and has a name and a focus ring', function (string $property, string $name) {
    $page = visit(dialogUrl(dialogTask()));

    $page->assertScript(styleOf($property, 'borderTopWidth'), '0px');
    $page->assertScript(styleOf($property, 'backgroundColor'), 'rgba(0, 0, 0, 0)');
    $page->assertScript(element($property).'.labels[0].innerText.trim()', $name);

    $page->hover($property);
    $page->assertScript(styleOf($property, 'backgroundColor').".startsWith('rgba(36, 36, 34, 0.0')");

    $page->script("() => { document.querySelector('{$property}').focus({ focusVisible: true }); }");
    $page->assertScript(styleOf($property, 'outlineWidth'), '2px');
    $page->assertScript(styleOf($property, 'outlineStyle'), 'solid');
})->with([
    'status' => ['#task-status', 'Status'],
    'assignees' => ['#task-assignees', 'Assignees'],
    'categories' => ['#task-categories', 'Categories'],
]);

test('the values line up 132px after their labels, and with the title', function () {
    $page = visit(dialogUrl(dialogTask()))->resize(1440, 900);

    $page->assertScript('Math.round('.measure('#task-status > *', 'left').' - '.measure(DIALOG.' dt', 'left').')', 132);
    $page->assertScript('Math.round('.measure(DIALOG.' dt', 'left').' - '.measure(DIALOG, 'left').')', 64);
});

test('the status is a pill, and its menu shows each status with its dot and name', function () {
    $task = dialogTask();
    $page = visit(dialogUrl($task));

    $page->assertScript(styleOf('#task-status > *', 'backgroundColor'), 'rgb(232, 225, 241)');
    $page->click('#task-status');

    $page->assertScript(STATUS_OPTIONS.'.map((option) => option.innerText.trim()).join()', 'Backlog,Todo,In Progress,Done');
    $page->assertScript(STATUS_OPTIONS.'.every((option) => option.querySelector("[data-slot=status-dot]") !== null)');

    $page->click('[role="option"]:last-child');

    $page->assertScript(element('#task-status').'.innerText.trim()', 'Done');
    $page->assertScript(element(columnSelector(Status::Done).' [data-slot="card"] a').'.innerText', 'Paint the shed');
});

test('a category can be created from the menu', function () {
    $task = dialogTask();
    Category::factory()->for($task->project)->create(['name' => 'Bug', 'color' => CategoryColor::Orange]);
    $page = visit(dialogUrl($task));

    $page->click('#task-categories');
    $page->fill('[role="menu"] input', 'Garden');
    $page->script(pressKey('Enter'));

    $page->assertScript(element('#task-categories').'.innerText.trim()', 'Garden');
});
