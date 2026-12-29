<?php

use App\Models\Task;

const DRAFT_SECTION = '[aria-labelledby="task-description-heading"]';
const DRAFT_EDITOR = DRAFT_SECTION.' .ProseMirror';
const UNSAVED_ICON = DRAFT_SECTION.' [role="img"][aria-label="Unsaved changes"]';
const SAVED_DESCRIPTION = DRAFT_SECTION.' .rte-static-renderer';

/** A script that clicks the button with this name, within the first element matching a selector. */
function clickButtonIn(string $container, string $name): string
{
    return "() => { Array.from(document.querySelectorAll('{$container} button')).find((button) => button.innerText.trim() === '{$name}').click(); }";
}

/** A script that lists the names of the description's buttons. */
function descriptionButtons(): string
{
    return "Array.from(document.querySelectorAll('".DRAFT_SECTION." button')).map((button) => button.innerText.trim()).join()";
}

/** Delete the Draft of a Task's description, opening its editor first if need be. */
function cancelDraft(mixed $page): void
{
    if ($page->script(element(DRAFT_EDITOR).' === null')) {
        $page->script(clickButtonIn(DRAFT_SECTION, 'Continue draft'));
        $page->assertScript(element(DRAFT_EDITOR).' !== null');
    }

    $page->script(clickButtonIn(DRAFT_SECTION, 'Cancel'));
}

/** A script that makes every request from now on take longer, so there is time to do something before it is answered. */
function slowRequests(): string
{
    return '() => { const send = XMLHttpRequest.prototype.send; XMLHttpRequest.prototype.send = function (...args) { setTimeout(() => send.apply(this, args), 700); }; }';
}

/** Start a Draft of a Task's description, leaving its editor open. */
function startDraft(mixed $page, string $text = 'Use the red paint.', string $button = 'Edit'): void
{
    $page->script(clickButtonIn(DRAFT_SECTION, $button));
    // The editor puts the caret at the end as it takes focus, which would interrupt anything typed before then.
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    $page->type(DRAFT_EDITOR, $text);
}

/** Start a Draft of a Task's description, and go back to reading it. */
function leaveDraft(mixed $page, string $text = 'Use the red paint.', string $button = 'Edit'): void
{
    startDraft($page, $text, $button);
    $page->script(pressKey('Escape'));
    $page->assertScript(element(DRAFT_EDITOR).' === null');
}

test('escape keeps the changes as a draft, and shows the saved description', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    leaveDraft($page);

    $page->assertScript(element(DIALOG).' !== null');
    $page->assertScript(element(SAVED_DESCRIPTION).'.innerText.trim()', 'Use the green paint.');
    $page->assertScript(element(UNSAVED_ICON).' !== null');
    $page->assertScript(descriptionButtons(), 'Continue draft');
});

test('a draft is continued from its button or the text of the description', function (string $script) {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    leaveDraft($page);
    $page->script($script);

    $page->assertScript(element(DRAFT_EDITOR).'?.innerText.trim()', 'Use the red paint.');
})->with([
    'the button' => fn (): string => clickButtonIn(DRAFT_SECTION, 'Continue draft'),
    'the text' => fn (): string => '() => { '.element(SAVED_DESCRIPTION.' p').'.click(); }',
]);

test('a draft of an empty description is continued in place of "Add a description…"', function () {
    $page = visit(dialogUrl(dialogTask(['description' => null])));

    leaveDraft($page, button: 'Add a description…');

    $page->assertScript(descriptionButtons(), 'Continue draft');
    $page->script(clickButtonIn(DRAFT_SECTION, 'Continue draft'));
    $page->assertScript(element(DRAFT_EDITOR).'?.innerText.trim()', 'Use the red paint.');
});

test('Cancel deletes the draft at once', function (string $makeDraft) {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    $makeDraft($page);
    cancelDraft($page);

    $page->assertScript(descriptionButtons(), 'Edit');
    $page->assertScript(element(UNSAVED_ICON).' === null');
    $page->script(clickButtonIn(DRAFT_SECTION, 'Edit'));
    $page->assertScript(element(DRAFT_EDITOR).'?.innerText.trim()', 'Use the green paint.');
})->with(['a new draft' => 'startDraft', 'a continued draft' => 'leaveDraft']);

test('hovering over the label says that there are unsaved changes, only while there is a draft', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));
    $label = DRAFT_SECTION.' h3';

    $page->hover($label);
    $page->wait(0.3);
    $page->assertScript(element('[role="tooltip"]').' === null');
    leaveDraft($page);
    $page->hover(DRAFT_SECTION.' p');
    $page->hover($label);

    $page->assertScript(element('[role="tooltip"]').'?.innerText', 'You have unsaved changes');
});

test('there is no draft when nothing was changed, or every change was undone', function (array $keys) {
    // The editor writes this list with "-", so what it holds differs from what is saved before anything is typed.
    $page = visit(dialogUrl(dialogTask(['description' => '* Green paint'])));

    $page->script(clickButtonIn(DRAFT_SECTION, 'Edit'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    foreach ($keys as $key) {
        $page->keys(DRAFT_EDITOR, $key);
    }
    $page->script(pressKey('Escape'));

    $page->assertScript(descriptionButtons(), 'Edit');
})->with([
    'nothing changed' => [[]],
    'a change undone' => [['s', 'Backspace']],
]);

test('saving a draft clears it', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    leaveDraft($page);
    $page->script(clickButtonIn(DRAFT_SECTION, 'Continue draft'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    $page->script(clickButtonIn(DRAFT_SECTION, 'Save'));

    $page->assertScript(element(SAVED_DESCRIPTION).'?.innerText.trim()', 'Use the red paint.');
    $page->assertScript(descriptionButtons(), 'Edit');
    expect($task->refresh()->description)->toBe('Use the red paint.');
});

test('a draft is kept when saving it fails', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    startDraft($page);
    $task->delete();
    $page->script(clickButtonIn(DRAFT_SECTION, 'Save'));
    $page->assertSee('The description could not be saved. Please try again.');
    $page->script(pressKey('Escape'));

    $page->assertScript(descriptionButtons(), 'Continue draft');
});

/** Change a Task's description as another Member would, and have the open page load it by saving a new title. */
function changeDescriptionElsewhere(mixed $page, Task $task, string $description): void
{
    $task->update(['description' => $description]);
    $page->fill('#task-title', 'Paint the fence');
    $page->keys('#task-title', 'Enter');
}

test('a draft warns that the description has changed since, and can still be saved', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));
    $warns = element(DRAFT_SECTION).'.innerText.includes("The description has changed since you started this draft")';

    leaveDraft($page);
    $page->assertScript($warns, false);
    changeDescriptionElsewhere($page, $task, 'Use the blue paint.');

    $page->assertScript(element(SAVED_DESCRIPTION).'.innerText.trim()', 'Use the blue paint.');
    $page->assertScript($warns);
    $page->script(clickButtonIn(DRAFT_SECTION, 'Continue draft'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    $page->assertScript($warns);
    $page->script(clickButtonIn(DRAFT_SECTION, 'Save'));
    $page->assertScript(element(SAVED_DESCRIPTION).'?.innerText.trim()', 'Use the red paint.');
    $page->assertScript($warns, false);
});

test('saving without a draft does not replace a description changed by someone else', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    $page->script(clickButtonIn(DRAFT_SECTION, 'Edit'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    changeDescriptionElsewhere($page, $task, 'Use the blue paint.');
    // The editor does not show that the page has loaded the other description.
    $page->wait(1);
    $page->script(clickButtonIn(DRAFT_SECTION, 'Save'));

    $page->assertScript(element(SAVED_DESCRIPTION).'?.innerText.trim()', 'Use the blue paint.');
    expect($task->refresh()->description)->toBe('Use the blue paint.');
});

/** The names of the footer's buttons while it asks what to do with a draft. */
const CLOSING_ANSWERS = 'Discard,Save';

/** The question the footer asks about a draft, which takes focus so that screen readers announce it. */
const CLOSING_QUESTION = 'Save your changes to the description?';

/** A script that lists the names of the footer's buttons. */
function draftFooterButtons(): string
{
    return "Array.from(document.querySelectorAll('".DIALOG_FOOTER." button')).map((button) => button.innerText.trim()).join()";
}

/** A script that presses the dialog's close button. */
function pressClose(): string
{
    return '() => { '.element(DIALOG.' > button:last-child').'.click(); }';
}

/** Close the Task while it has a Draft, and wait to be asked about it. */
function closeWithDraft(mixed $page): void
{
    $page->script(pressClose());
    $page->assertScript(draftFooterButtons(), CLOSING_ANSWERS);
    $page->assertScript('document.activeElement.innerText', CLOSING_QUESTION);
}

test('closing a task with a draft asks about it in the footer', function (string $makeDraft, string $close) {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])))->resize(1440, 900);

    $makeDraft($page);
    $page->script($close);

    $page->assertScript(draftFooterButtons(), CLOSING_ANSWERS);
    $page->assertScript('document.activeElement.innerText', CLOSING_QUESTION);
    $page->assertScript(element(DIALOG).'.dataset.state', 'open');
})->with(['while editing' => 'startDraft', 'while reading' => 'leaveDraft'])->with([
    'the close button' => fn (): string => pressClose(),
    'a click outside' => fn (): string => "() => { const at = { bubbles: true, cancelable: true, pointerType: 'mouse', button: 0 }; const overlay = document.querySelector('[data-slot=\"dialog-overlay\"]'); overlay.dispatchEvent(new PointerEvent('pointerdown', at)); overlay.click(); }",
]);

test('a second escape asks about the draft, rather than closing the task', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    leaveDraft($page);
    $page->script(pressKey('Escape'));

    $page->assertScript(draftFooterButtons(), CLOSING_ANSWERS);
});

test('a task without a draft closes at once, even while its description is open', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    $page->script(clickButtonIn(DRAFT_SECTION, 'Edit'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    $page->script(pressClose());

    $page->assertScript(element(DIALOG).' === null');
});

test('continuing the draft answers the question by going back to the editor', function (string $script) {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    leaveDraft($page);
    closeWithDraft($page);
    $page->script($script);

    $page->assertScript(draftFooterButtons(), 'Delete task');
    $page->assertScript(element(DRAFT_EDITOR).'?.innerText.trim()', 'Use the red paint.');
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
})->with([
    'the button' => fn (): string => clickButtonIn(DRAFT_SECTION, 'Continue draft'),
    'the text' => fn (): string => '() => { '.element(SAVED_DESCRIPTION.' p').'.click(); }',
    'escape' => fn (): string => pressKey('Escape'),
]);

test('going back to an open editor answers the question', function (Closure $goBack) {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    startDraft($page);
    closeWithDraft($page);
    $goBack($page);

    $page->assertScript(draftFooterButtons(), 'Delete task');
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    $page->assertScript(element(DRAFT_EDITOR).'.innerText.includes("Use the red paint.")');
})->with([
    'clicking in it' => [fn (mixed $page) => $page->click(DRAFT_EDITOR)],
    'typing in it' => [fn (mixed $page) => $page->keys(DRAFT_EDITOR, 'a')],
    'escape' => [fn (mixed $page) => $page->script(pressKey('Escape'))],
]);

test('"Discard" closes the task, and the draft is gone when it is opened again', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    leaveDraft($page);
    closeWithDraft($page);
    $page->script(clickButtonIn(DIALOG_FOOTER, 'Discard'));

    $page->assertScript(element(DIALOG).' === null');
    expect($task->refresh()->description)->toBe('Use the green paint.');
    $page->click('[data-slot="card"] a');
    $page->assertScript(element(SAVED_DESCRIPTION).'?.innerText.trim()', 'Use the green paint.');
    $page->assertScript(descriptionButtons(), 'Edit');
});

test('"Save" saves the draft and closes the task', function (string $makeDraft) {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    $makeDraft($page);
    closeWithDraft($page);
    $page->script(clickButtonIn(DIALOG_FOOTER, 'Save'));

    $page->assertScript(element(DIALOG).' === null');
    $page->assertPathIs(route('projects.show', $task->project, absolute: false));
    expect($task->refresh()->description)->toBe('Use the red paint.');
})->with(['while editing' => 'startDraft', 'while reading' => 'leaveDraft']);

test('a draft that could not be saved while closing stays open with the error', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    leaveDraft($page, '![A shed](https://example.com/shed.png)'.str_repeat('a', 70000));
    closeWithDraft($page);
    $page->script(clickButtonIn(DIALOG_FOOTER, 'Save'));

    $page->assertScript(element(DRAFT_SECTION).'.innerText.includes("must not be greater than")');
    $page->assertScript(element(DRAFT_EDITOR).' !== null');
    $page->assertScript(draftFooterButtons(), 'Delete task');
    expect($task->refresh()->description)->toBe('Use the green paint.');
});

test('a draft cannot be saved while closing until its images have uploaded', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    startDraft($page);
    $page->script(pasteImageSlowly(DRAFT_EDITOR));
    closeWithDraft($page);
    $save = "Array.from(document.querySelectorAll('".DIALOG_FOOTER." button')).at(-1)";

    $page->assertScript($save.'.disabled');
    $page->script('() => window.finishUpload()');
    $page->assertScript($save.'.disabled', false);
});

test('deleting a task with a draft asks nothing more', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    leaveDraft($page);
    $page->script(clickButtonIn(DIALOG_FOOTER, 'Delete task'));
    $page->assertScript('document.activeElement.innerText', 'Keep it');
    $page->script(clickButtonIn(DIALOG_FOOTER, 'Delete task'));

    $page->assertScript(element(DIALOG).' === null');
    $page->assertSee('Task deleted.');
});

test('on a phone, the question is shown even while the keyboard is open', function () {
    $page = visitOnPhone(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    startDraft($page);
    $page->script("() => document.documentElement.setAttribute('data-keyboard-open', '')");
    $page->assertScript(styleOf(DIALOG_FOOTER, 'display'), 'none');
    $page->script(pressClose());

    $page->assertScript(draftFooterButtons(), CLOSING_ANSWERS);
    $page->assertScript(styleOf(DIALOG_FOOTER, 'display').' !== "none"');
});

/** A script that says whether the browser would warn before leaving the page. */
const WARNS_BEFORE_LEAVING = "(() => { const event = new Event('beforeunload', { cancelable: true }); window.dispatchEvent(event); return event.defaultPrevented; })()";

test('the browser warns before leaving the page only while there is a draft', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    $page->assertScript(WARNS_BEFORE_LEAVING, false);
    leaveDraft($page);
    $page->assertScript(WARNS_BEFORE_LEAVING);
    cancelDraft($page);
    $page->assertScript(WARNS_BEFORE_LEAVING, false);
});

test('going back closes the task and discards its draft, which can be undone', function (string $makeDraft) {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(route('projects.show', $task->project));

    $page->click('[data-slot="card"] a');
    $page->assertScript(element(SAVED_DESCRIPTION).' !== null');
    $makeDraft($page);
    $page->script('() => history.back()');

    $page->assertScript(element(DIALOG).' === null');
    $page->assertSee('Draft discarded');
    $page->script(clickButtonIn('[data-sonner-toast]', 'Undo'));

    $page->assertScript(descriptionButtons(), 'Continue draft');
    $page->assertPathIs(route('projects.tasks.show', [$task->project, $task], absolute: false));
    $page->script(clickButtonIn(DRAFT_SECTION, 'Continue draft'));
    $page->assertScript(element(DRAFT_EDITOR).'?.innerText.trim()', 'Use the red paint.');
})->with(['while editing' => 'startDraft', 'while reading' => 'leaveDraft']);

test('undo gives the draft back once, not every time the task is opened', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(route('projects.show', $task->project));

    $page->click('[data-slot="card"] a');
    $page->assertScript(element(SAVED_DESCRIPTION).' !== null');
    leaveDraft($page);
    $page->script('() => history.back()');
    $page->assertSee('Draft discarded');
    $page->script(clickButtonIn('[data-sonner-toast]', 'Undo'));
    $page->assertScript(descriptionButtons(), 'Continue draft');
    cancelDraft($page);
    $page->script(pressClose());
    $page->assertScript(element(DIALOG).' === null');
    $page->click('[data-slot="card"] a');

    $page->assertScript(descriptionButtons(), 'Edit');
});

test('going back from a task without a draft says nothing', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(route('projects.show', $task->project));

    $page->click('[data-slot="card"] a');
    $page->assertScript(element(SAVED_DESCRIPTION).' !== null');
    $page->script('() => history.back()');

    $page->assertScript(element(DIALOG).' === null');
    $page->assertDontSee('Draft discarded');
});

test('a new draft does not ask about closing after the last one was deleted while asking', function (string $makeDraft, string $button) {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    $makeDraft($page);
    closeWithDraft($page);
    $page->script(clickButtonIn(DRAFT_SECTION, $button));
    $page->assertScript(draftFooterButtons(), 'Delete task');
    startDraft($page);

    $page->wait(0.3);
    $page->assertScript(draftFooterButtons(), 'Delete task');
})->with(['Cancel' => ['startDraft', 'Cancel'], 'Save' => ['startDraft', 'Save']]);

test('a task opened again after discarding or saving does not ask about closing on the first change', function (string $answer) {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    leaveDraft($page);
    closeWithDraft($page);
    // The board takes longer to load than the dialog takes to animate closed.
    $page->script(slowRequests());
    $page->script(clickButtonIn(DIALOG_FOOTER, $answer));
    $page->assertPathIs(route('projects.show', $task->project, absolute: false));
    $page->assertScript(element(DIALOG).' === null');
    $page->click('[data-slot="card"] a');
    $page->assertScript(element(SAVED_DESCRIPTION).' !== null');
    $page->script(clickButtonIn(DRAFT_SECTION, 'Edit'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    $page->keys(DRAFT_EDITOR, 'Enter');
    $page->keys(DRAFT_EDITOR, 'a');

    $page->wait(0.3);
    $page->assertScript(draftFooterButtons(), 'Delete task');
})->with(['Discard', 'Save']);

test('a description left open is closed when its task is opened again', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    $page->script(clickButtonIn(DRAFT_SECTION, 'Edit'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    // The board takes longer to load than the dialog takes to animate closed.
    $page->script(slowRequests());
    $page->script(pressClose());
    $page->assertPathIs(route('projects.show', $task->project, absolute: false));
    $page->click('[data-slot="card"] a');

    $page->assertScript(element(SAVED_DESCRIPTION).'?.innerText.trim()', 'Use the green paint.');
    $page->assertScript(element(DRAFT_EDITOR).' === null');
});

test('escape does not lose an image that is still uploading', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    startDraft($page);
    $page->script(pasteImageSlowly(DRAFT_EDITOR));
    $page->script(pressKey('Escape'));
    $page->wait(0.3);
    $page->script('() => window.finishUpload()');

    $page->assertScript(element(DRAFT_EDITOR.' img').' !== null');
});

test('closing a task while its first change is an image still uploading asks about it', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    $page->script(clickButtonIn(DRAFT_SECTION, 'Edit'));
    $page->assertScript('document.activeElement === '.element(DRAFT_EDITOR));
    $page->script(pasteImageSlowly(DRAFT_EDITOR));
    $page->assertScript(WARNS_BEFORE_LEAVING);
    closeWithDraft($page);
    $page->script('() => window.finishUpload()');

    $page->assertScript(element(DRAFT_EDITOR.' img').' !== null');
    $page->assertScript(draftFooterButtons(), CLOSING_ANSWERS);
});

test('closing a task while its description is being saved waits for the save, without asking', function () {
    $task = dialogTask(['description' => 'Use the green paint.']);
    $page = visit(dialogUrl($task));

    startDraft($page);
    $page->script(slowRequests());
    $page->script(clickButtonIn(DRAFT_SECTION, 'Save'));
    $page->script(pressClose());
    $page->wait(0.2);

    // Read once, as an assertion would wait until the save is done.
    expect($page->script(draftFooterButtons()))->toBe('Delete task');
    $page->assertScript(element(SAVED_DESCRIPTION).'?.innerText.trim()', 'Use the red paint.');
    expect($task->refresh()->description)->toBe('Use the red paint.');
});

test('what is typed while a description is being saved is kept as a draft', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    startDraft($page);
    $page->script(slowRequests());
    $page->script(clickButtonIn(DRAFT_SECTION, 'Save'));
    $page->type(DRAFT_EDITOR, 'Use the blue paint.');

    $page->assertScript(element(SAVED_DESCRIPTION).'?.innerText.trim()', 'Use the red paint.');
    $page->assertScript(descriptionButtons(), 'Continue draft');
    $page->assertScript(element(DRAFT_SECTION).'.innerText.includes("has changed since")', false);
    $page->script(clickButtonIn(DRAFT_SECTION, 'Continue draft'));
    $page->assertScript(element(DRAFT_EDITOR).'?.innerText.trim()', 'Use the blue paint.');
});
