<?php

use App\Enums\Status;
use App\Models\Category;
use App\Models\Project;

/** The button that creates the Task. */
const CREATE_BUTTON = DIALOG_FOOTER.' button:last-child';

test('the new task dialog has the same size, position, header and title style as the task dialog', function () {
    $page = visit(boardUrl())->resize(1440, 900);

    $page->click(NEW_TASK);

    $page->assertScript(element(DIALOG).'.offsetWidth', 720);
    $page->assertScript('Math.round('.measure(DIALOG, 'top').')', 72);
    $page->assertScript(element(DIALOG.' [data-slot="dialog-title"]').".innerText.replace(/\\s+/g, ' ').trim()", 'Optigo / New task');
    $page->assertScript(styleOf(DIALOG.' [data-slot="dialog-header"]', 'borderBottomWidth'), '0px');
    $page->assertScript(styleOf('#new-task-title', 'fontSize'), '28px');
    $page->assertScript(styleOf('#new-task-title', 'fontWeight'), '700');
});

test('each property has an icon and a label, with its value 132px after, as in the task dialog', function (string $property, string $name) {
    $page = visit(boardUrl())->resize(1440, 900);
    $label = "label[for=\"{$property}\"]";

    $page->click(NEW_TASK);

    $page->assertScript(element($label).'.innerText.trim()', $name);
    $page->assertScript(element("{$label} svg").' !== null');
    $page->assertScript('Math.round('.measure("#{$property} > *", 'left').' - '.measure($label, 'left').')', 132);
    $page->assertScript('Math.round('.measure($label, 'left').' - '.measure(DIALOG, 'left').')', 64);
})->with([
    'status' => ['new-task-status', 'Status'],
    'assignees' => ['new-task-assignees', 'Assignees'],
    'categories' => ['new-task-categories', 'Categories'],
]);

test('the description has the same box and text size as when editing an existing one', function () {
    $page = visit(boardUrl())->resize(1440, 900);
    $description = '[aria-labelledby="new-task-description-heading"]';
    $box = "{$description} [data-slot=\"editor-box\"]";
    $editor = "{$description} .ProseMirror";

    $page->click(NEW_TASK);

    $page->assertScript(element($box).' !== null');
    $page->assertScript(styleOf($box, 'borderRadius'), '8px');
    $page->assertScript(styleOf("{$editor} p", 'fontSize'), '15px');
    $page->assertScript(styleOf("{$editor} p", 'lineHeight'), '24.75px');
    $page->assertScript('Math.round('.measure($box, 'left').' - '.measure("{$description} h3", 'left').')', 0);
    $page->assertScript('Math.round('.measure($box, 'right').' - '.measure($description, 'right').')', 0);

    $page->click($editor);
    $page->assertScript(styleOf($box, 'borderTopColor'), 'rgb(59, 120, 196)');
});

test('the footer has the tip in small text on the left, then a quiet "Cancel" and a primary "Create task" on the right', function () {
    $page = visit(boardUrl())->resize(1440, 900);

    $page->click(NEW_TASK);

    $page->assertScript(element(DIALOG_FOOTER.' p').".innerText.replace(/\\s+/g, ' ').startsWith('Tip: press')");
    $page->assertScript(styleOf(DIALOG_FOOTER.' p', 'fontSize'), '13px');
    $page->assertScript("Array.from(document.querySelectorAll('".DIALOG_FOOTER." button')).map((button) => button.innerText.trim()).join()", 'Cancel,Create task');
    $page->assertScript(measure(DIALOG_FOOTER.' p', 'right').' < '.measure(DIALOG_FOOTER.' button', 'left'));
    $page->assertScript('Math.round('.measure(DIALOG, 'right').' - '.measure(CREATE_BUTTON, 'right').')', 14);
    $page->assertScript(styleOf(DIALOG_FOOTER.' button', 'backgroundColor'), 'rgba(0, 0, 0, 0)');
    $page->assertScript(styleOf(CREATE_BUTTON, 'backgroundColor').' === '.styleOf(NEW_TASK, 'backgroundColor'));
});

test('pressing C opens the dialog with focus in the title, and escape cancels', function () {
    $page = visit(boardUrl());
    $page->assertScript(element(NEW_TASK).' !== null');

    $page->script(pressKey('c'));
    $page->assertScript('document.activeElement === '.element('#new-task-title'));
    $page->assertValue('#new-task-title', '');

    $page->fill('#new-task-title', 'Paint the fence');
    $page->script(pressKey('Escape'));

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(element('[data-slot="card"]').' === null');
});

test('⌘/Ctrl+Enter creates the task at the top of Todo, from the title or the description', function (string $keys, string $field) {
    $task = dialogTask();
    $page = visit(route('projects.show', $task->project));
    $cards = "Array.from(document.querySelectorAll('".columnSelector(Status::Todo)." [data-slot=\"card\"] a')).map((link) => link.innerText).join()";

    $page->click(NEW_TASK);
    $page->fill('#new-task-title', 'Paint the fence');
    $page->keys($field, $keys);

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript($cards, 'Paint the fence,Paint the shed');
})->with([
    '⌘ in the title' => ['Meta+Enter', '#new-task-title'],
    'Ctrl in the description' => ['Control+Enter', '[role="dialog"] .ProseMirror'],
]);

test('the shortcut does not save a "/" while the add button\'s menu is open', function () {
    $task = dialogTask();
    $page = visit(route('projects.show', $task->project))->resize(1440, 900);

    $page->click(NEW_TASK);
    $page->fill('#new-task-title', 'Paint the fence');
    $page->hover(DIALOG.' .ProseMirror p');
    $page->click(DIALOG.' .block-editor-add-block');
    $page->assertScript(element('.block-editor-slash-menu').' !== null');
    $page->keys(DIALOG.' .ProseMirror', 'Meta+Enter');

    $page->assertScript(element(DIALOG).' === null');
    expect($task->project->tasks()->where('title', 'Paint the fence')->sole()->description)->toBeNull();
});

test('a task is added to the top of the status chosen for it', function () {
    $task = dialogTask(['status' => Status::Done]);
    $page = visit(route('projects.show', $task->project));

    $page->click(NEW_TASK);
    $page->fill('#new-task-title', 'Paint the fence');
    $page->click('#new-task-status');
    $page->click('[role="option"]:last-child');
    $page->assertScript(element('#new-task-status').'.innerText.trim()', 'Done');
    $page->click(CREATE_BUTTON);

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(element(columnSelector(Status::Done).' [data-slot="card"] a').'.innerText', 'Paint the fence');
});

test('a missing title is reported below the title, which takes focus', function () {
    $page = visit(boardUrl());

    $page->click(NEW_TASK);
    $page->click(CREATE_BUTTON);

    $page->assertScript(element('#new-task-title + p').'?.innerText', 'The title field is required.');
    $page->assertScript('document.activeElement === '.element('#new-task-title'));
});

test('a category that can no longer be used is reported beside the categories', function () {
    $url = boardUrl();
    $category = Category::factory()->for(Project::query()->where('key', 'LONG')->sole())->create(['name' => 'Bug']);
    $page = visit($url);

    $page->click(NEW_TASK);
    $page->fill('#new-task-title', 'Paint the fence');
    $page->click('#new-task-categories');
    $page->click('[role="menuitemcheckbox"]');
    $page->assertScript(element('#new-task-categories').'.innerText.trim()', 'Bug');
    $page->script(pressKey('Escape'));
    $page->assertScript(element('[role="menu"]').' === null');
    $category->delete();
    $page->click(CREATE_BUTTON);

    $page->assertScript(element('#new-task-categories + p').' !== null');
    $page->assertScript(element('#new-task-categories + p').'.innerText.length > 0');
});
