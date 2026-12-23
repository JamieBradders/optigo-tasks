<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;

const NEW_TASK_FIELD = '[data-slot="kanban-column"] form input';
const SHOW_ALL = '[data-slot="kanban-column"] button[aria-pressed]';

/** A selector for the "New task" row that ends a Status's column. */
function newTaskRow(Status $status, string $name): string
{
    return columnSelector($status)." button[aria-label=\"New task in {$name}\"]";
}

/** A selector for a Status's column, which is the area that accepts a dropped card. */
function columnSelector(Status $status): string
{
    return "[data-slot=\"kanban-column\"][data-value=\"{$status->value}\"]";
}

/** A selector for the tinted panel drawn in a Status's column. */
function panelSelector(Status $status): string
{
    return columnSelector($status).' > div';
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

/** A script that reads one of the first matching element's computed styles. */
function styleOf(string $selector, string $property): string
{
    return 'getComputedStyle('.element($selector).").{$property}";
}

/** A script that drags the first card in a column by mouse, and drops it a distance above the bottom of another column. */
function dragFirstCard(Status $from, Status $to, int $aboveBottom): string
{
    $card = element(columnSelector($from).' [data-slot="kanban-item"]');
    $target = element(columnSelector($to));

    return <<<JS
        async () => {
            const start = {$card}.getBoundingClientRect();
            const end = {$target}.getBoundingClientRect();
            const from = { x: start.left + 20, y: start.top + 10 };
            const to = { x: end.left + end.width / 2, y: end.bottom - {$aboveBottom} };
            const send = async (type, target, progress) => {
                target.dispatchEvent(new MouseEvent(type, {
                    bubbles: true,
                    cancelable: true,
                    button: 0,
                    clientX: from.x + (to.x - from.x) * progress,
                    clientY: from.y + (to.y - from.y) * progress,
                }));
                await new Promise((resolve) => setTimeout(resolve, 50));
            };

            await send('mousedown', {$card}, 0);

            for (const progress of [0.25, 0.5, 0.75, 1, 1]) {
                await send('mousemove', document, progress);
            }

            await send('mouseup', document, 1);
        }
        JS;
}

test('each status has its own pill, naming it beside a dot, and its own tint', function (Status $status, string $name, string $pill, string $dot, string $tint) {
    $page = visit(boardUrl());
    $heading = columnSelector($status).' h2';

    $page->assertScript(element($heading).'.innerText', $name);
    $page->assertScript(styleOf($heading.' > span', 'backgroundColor'), $pill);
    $page->assertScript(styleOf($heading.' > span > span', 'backgroundColor'), $dot);
    $page->assertScript(styleOf(panelSelector($status), 'backgroundColor'), $tint);
    $page->assertNoJavaScriptErrors();
})->with([
    [Status::Backlog, 'Backlog', 'rgb(231, 230, 226)', 'rgb(146, 145, 139)', 'rgb(248, 248, 246)'],
    [Status::Todo, 'Todo', 'rgb(232, 225, 241)', 'rgb(154, 124, 191)', 'rgb(250, 248, 252)'],
    [Status::InProgress, 'In Progress', 'rgb(217, 231, 245)', 'rgb(84, 144, 200)', 'rgb(245, 249, 252)'],
    [Status::Done, 'Done', 'rgb(219, 236, 223)', 'rgb(94, 159, 120)', 'rgb(245, 250, 246)'],
]);

test('columns share the width of the page, from 224px to 320px each', function (int $pageWidth, int $columnWidth) {
    $page = visit(boardUrl())->resize($pageWidth, 800);

    $page->assertScript("Array.from(document.querySelectorAll('[data-slot=\"kanban-column\"]')).map((column) => column.getBoundingClientRect().width).join()", implode(',', array_fill(0, 4, $columnWidth)));
    $page->assertScript(measure(columnSelector(Status::Todo), 'left').' - '.measure(columnSelector(Status::Backlog), 'right'), 12);
})->with([
    'widest' => [1800, 320],
    'shared' => [1440, 272],
    'narrowest' => [1000, 224],
]);

test('the board scrolls sideways, without the page, when its columns do not fit', function () {
    $page = visit(boardUrl())->resize(1000, 800);
    $board = element('[data-slot="kanban-board"]');

    $page->assertScript("{$board}.scrollWidth > {$board}.clientWidth");
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});

test('a column is only as tall as its tasks', function () {
    $url = boardUrl();
    addTasks(Status::Todo, 'Paint the shed');
    $page = visit($url);

    $page->assertScript(measure(panelSelector(Status::Backlog), 'height'), 84);
    $page->assertScript(measure(panelSelector(Status::Todo), 'height').' > 84');
    $page->assertDontSee('No tasks');
});

test('a card can be dropped far below a column\'s last card', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    addTasks(Status::Todo, 'Mow the lawn', 'Trim the hedge');
    $page = visit($url);

    $page->script(dragFirstCard(Status::Backlog, Status::Todo, aboveBottom: 20));

    $page->assertScript(titlesIn(Status::Todo), 'Mow the lawn,Trim the hedge,Paint the shed');
    $page->refresh();
    $page->assertScript(titlesIn(Status::Todo), 'Mow the lawn,Trim the hedge,Paint the shed');
});

test('a card can be dropped anywhere in an empty column', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    $page = visit($url);

    $page->script(dragFirstCard(Status::Backlog, Status::InProgress, aboveBottom: 20));

    $page->assertScript(titlesIn(Status::InProgress), 'Paint the shed');
    $page->refresh();
    $page->assertScript(titlesIn(Status::InProgress), 'Paint the shed');
});

test('a card can be moved to another column with the keyboard', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    $page = visit($url);
    $card = '[data-slot="kanban-item"]';

    $page->keys($card, 'Space')->wait(0.2);
    $page->keys($card, 'ArrowRight')->wait(0.4);
    $page->keys($card, 'Space')->wait(0.4);

    $page->assertScript(titlesIn(Status::Todo), 'Paint the shed');
    $page->refresh();
    $page->assertScript(titlesIn(Status::Todo), 'Paint the shed');
});

test('the new task row ends the column in its status\'s text colour', function () {
    $url = boardUrl();
    addTasks(Status::Todo, 'Paint the shed');
    $page = visit($url);
    $row = newTaskRow(Status::Todo, 'Todo');

    $page->assertScript(element($row).'.innerText.trim()', 'New task');
    $page->assertScript(styleOf($row, 'color'), 'rgb(89, 64, 122)');
    $page->assertScript(measure($row, 'top').' >= '.measure(columnSelector(Status::Todo).' [data-slot="card"]', 'bottom'));
});

test('a column with tasks also has a plus in its top right corner that opens the field', function () {
    $url = boardUrl();
    addTasks(Status::Done, 'Paint the shed');
    $page = visit($url);
    $plus = columnSelector(Status::Done).' header button[aria-label="Add task to Done"]';

    $page->assertScript(measure(panelSelector(Status::Done), 'right').' - '.measure($plus, 'right'), 8);
    $page->assertNotPresent(columnSelector(Status::Todo).' header button');

    $page->click($plus);

    $page->assertScript('document.activeElement === '.element(NEW_TASK_FIELD));
    $page->assertPresent(columnSelector(Status::Done).' form');
});

test('new task opens a focused field at the top of a long column, and scrolls it into view', function () {
    $url = boardUrl();
    addTasks(Status::Todo, ...array_map(fn (int $number): string => "Task {$number}", range(1, 30)));
    $page = visit($url);

    $page->click(newTaskRow(Status::Todo, 'Todo'));

    $page->assertScript('document.activeElement === '.element(NEW_TASK_FIELD));
    $page->assertScript(measure(NEW_TASK_FIELD, 'bottom').' <= '.measure(columnSelector(Status::Todo).' [data-slot="card"]', 'top'));
    $page->assertScript(measure(columnSelector(Status::Todo).' h2', 'top').' >= 0');
    $page->assertScript(measure(NEW_TASK_FIELD, 'bottom').' <= window.innerHeight');
});

test('enter and add task both add the task to the top, then leave the field open, empty and focused', function () {
    $page = visit(boardUrl());

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->fill(NEW_TASK_FIELD, 'Paint the shed')->keys(NEW_TASK_FIELD, 'Enter');

    $page->assertScript(titlesIn(Status::Todo), 'Paint the shed');
    $page->assertValue(NEW_TASK_FIELD, '');

    $page->fill(NEW_TASK_FIELD, 'Mow the lawn')->click('Add task');

    $page->assertScript(titlesIn(Status::Todo), 'Mow the lawn,Paint the shed');
    $page->assertValue(NEW_TASK_FIELD, '');
    $page->assertScript('document.activeElement === '.element(NEW_TASK_FIELD));
});

test('add task keeps the field open when nothing has been typed', function () {
    $page = visit(boardUrl());

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->click('Add task');

    $page->assertScript('document.activeElement === '.element(NEW_TASK_FIELD));
});

test('escape and cancel close the field without adding what was typed', function (Closure $close) {
    $page = visit(boardUrl());

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->fill(NEW_TASK_FIELD, 'Paint the shed');
    $close($page);

    $page->assertNotPresent(NEW_TASK_FIELD);
    $page->assertPresent(newTaskRow(Status::Todo, 'Todo'));
    $page->assertDontSee('Paint the shed');
})->with([
    'escape in the field' => [fn ($page) => $page->keys(NEW_TASK_FIELD, 'Escape')],
    'escape on a button' => [fn ($page) => $page->keys('[data-slot="kanban-column"] form button[type="submit"]', 'Escape')],
    'cancel' => [fn ($page) => $page->click('Cancel')],
]);

test('leaving the field closes it only while it is empty', function () {
    $page = visit(boardUrl());

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->keys(NEW_TASK_FIELD, 'Tab');

    $page->assertPresent(NEW_TASK_FIELD);

    $page->fill(NEW_TASK_FIELD, 'Paint the shed')->click('main > header h1');

    $page->assertValue(NEW_TASK_FIELD, 'Paint the shed');

    $page->clear(NEW_TASK_FIELD)->click('main > header h1');

    $page->assertNotPresent(NEW_TASK_FIELD);
});

test('clicking the empty field\'s own card keeps it open', function () {
    $page = visit(boardUrl());

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->click('[data-slot="kanban-column"] form', ['position' => ['x' => 4, 'y' => 4]]);

    $page->assertScript('document.activeElement === '.element(NEW_TASK_FIELD));
});

test('clicking a task closes the empty field above it and opens the task', function () {
    $url = boardUrl();
    addTasks(Status::Todo, 'Paint the shed', 'Mow the lawn');
    $page = visit($url);

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->click(columnSelector(Status::Todo).' [data-slot="kanban-item"]:first-child a');

    $page->assertSeeIn('[role="dialog"]', 'LONG-1');
    $page->assertNotPresent(NEW_TASK_FIELD);
});

test('choosing another column\'s new task row moves the empty field there', function () {
    $page = visit(boardUrl());

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->click(newTaskRow(Status::Done, 'Done'))->wait(0.2);

    $page->assertPresent(columnSelector(Status::Done).' form');
    $page->assertNotPresent(columnSelector(Status::Todo).' form');
});

test('a refused title is explained inside the card', function () {
    $page = visit(boardUrl());

    $page->click(newTaskRow(Status::Todo, 'Todo'));
    $page->script(element(NEW_TASK_FIELD).'.removeAttribute("maxlength")');
    $page->fill(NEW_TASK_FIELD, str_repeat('a', 256))->keys(NEW_TASK_FIELD, 'Enter');

    $page->assertSeeIn('[data-slot="kanban-column"] form', 'must not be greater than 255 characters');
    $page->assertAttribute(NEW_TASK_FIELD, 'aria-invalid', 'true');
});

test('show all adds the tasks completed before the done window, and says whether it is on', function () {
    $url = boardUrl();
    addTasks(Status::Done, 'Paint the shed', 'Mow the lawn');
    Task::query()->where('title', 'Mow the lawn')->update(['completed_at' => now()->subDays(15)]);
    $page = visit($url);
    $offBackground = $page->script(styleOf(SHOW_ALL, 'backgroundColor'));

    $page->assertAttribute(SHOW_ALL, 'aria-pressed', 'false');
    $page->assertScript(titlesIn(Status::Done), 'Paint the shed');

    $page->hover(SHOW_ALL)->wait(0.3);
    $hoveredBackground = $page->script(styleOf(SHOW_ALL, 'backgroundColor'));

    $page->click(SHOW_ALL);

    $page->assertAttribute(SHOW_ALL, 'aria-pressed', 'true');
    $page->assertScript(titlesIn(Status::Done), 'Paint the shed,Mow the lawn');
    $page->assertScript(styleOf(SHOW_ALL, 'backgroundColor').' !== "'.$hoveredBackground.'"');

    $page->hover('main > header h1')->wait(0.3);

    $page->assertScript(styleOf(SHOW_ALL, 'backgroundColor').' !== "'.$offBackground.'"');

    $page->click(SHOW_ALL);

    $page->assertAttribute(SHOW_ALL, 'aria-pressed', 'false');
    $page->assertScript(titlesIn(Status::Done), 'Paint the shed');
});

test('show all explains itself in a tooltip', function () {
    $page = visit(boardUrl());

    $page->hover(SHOW_ALL);

    $page->assertSeeIn('[data-slot="tooltip-content"]', 'Include tasks completed more than 14 days ago');
});
