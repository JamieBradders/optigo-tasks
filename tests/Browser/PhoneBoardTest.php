<?php

use App\Enums\Status;
use App\Models\Task;

/** A script that lists the columns on screen. */
function shownColumns(): string
{
    return "Array.from(document.querySelectorAll('[data-slot=\"kanban-column\"]')).filter((column) => column.checkVisibility()).map((column) => column.dataset.value).join()";
}

/** A script that touches the first card on screen, waits, and moves the finger down in steps before lifting it. */
function dragFirstCardByTouch(int $holdFor, int $distance): string
{
    return <<<JS
        async () => {
            const card = Array.from(document.querySelectorAll('[data-slot="kanban-item"]')).find((item) => item.checkVisibility());
            const { left, top } = card.getBoundingClientRect();
            const pause = (time) => new Promise((resolve) => setTimeout(resolve, time));
            const send = (type, moved) => {
                const touch = new Touch({ identifier: 1, target: card, clientX: left + 60, clientY: top + 20 + moved });
                const touches = type === 'touchend' ? [] : [touch];

                return card.dispatchEvent(new TouchEvent(type, { bubbles: true, cancelable: true, touches, targetTouches: touches, changedTouches: [touch] }));
            };

            send('touchstart', 0);
            await pause({$holdFor});
            let wasScrollAllowed = true;

            for (const progress of [0.25, 0.5, 0.75, 1, 1]) {
                wasScrollAllowed = send('touchmove', {$distance} * progress) && wasScrollAllowed;
                await pause(50);
            }

            const wasDragging = document.querySelector('[data-slot="kanban"]').dataset.dragging === 'true';
            const isClickAllowed = send('touchend', {$distance});

            // A browser follows a touch that stayed still, and was not cancelled, with a click.
            if (isClickAllowed && {$distance} === 0) {
                card.querySelector('a').click();
            }

            return { wasDragging, wasScrollAllowed };
        }
        JS;
}

test('a phone shows one status at a time, starting with backlog', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    addTasks(Status::Todo, 'Mow the lawn');
    $page = visitOnPhone($url);

    $page->assertScript(shownColumns(), 'backlog');
    $page->assertAttribute(pillSelector(Status::Backlog), 'aria-pressed', 'true');
    $page->assertAttribute(pillSelector(Status::Todo), 'aria-pressed', 'false');

    $page->click(pillSelector(Status::Todo));

    $page->assertScript(shownColumns(), 'todo');
    $page->assertAttribute(pillSelector(Status::Backlog), 'aria-pressed', 'false');
    $page->assertAttribute(pillSelector(Status::Todo), 'aria-pressed', 'true');
    $page->assertScript(styleOf(pillSelector(Status::Todo).' > span', 'backgroundColor'), 'rgb(232, 225, 241)');
    $page->assertNoJavaScriptErrors();
});

test('a wider window shows every column, and no pills', function () {
    $page = visit(boardUrl())->resize(768, 800);

    $page->assertScript(shownColumns(), 'backlog,todo,in_progress,done');
    $page->assertScript(element(PILLS).'.checkVisibility()', false);
});

test('the board fills the width of a phone, with larger titles', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    $page = visitOnPhone($url);

    $page->assertScript(measure(columnSelector(Status::Backlog), 'left'), 12);
    $page->assertScript(measure(columnSelector(Status::Backlog), 'width'), 366);
    $page->assertScript(styleOf('[data-slot="card"] a', 'fontSize'), '15px');
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});

test('the pills fit on a phone, and scroll sideways on a narrower one', function () {
    $page = visitOnPhone(boardUrl());

    $page->assertScript(element(PILLS).'.scrollWidth <= '.element(PILLS).'.clientWidth');
    $page->assertScript("Math.min(...Array.from(document.querySelectorAll('".PILLS." button')).map((pill) => pill.getBoundingClientRect().height))", 44);

    $page->resize(320, 700);

    $page->assertScript(element(PILLS).'.scrollWidth > '.element(PILLS).'.clientWidth');
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $page->script(element(pillSelector(Status::Done)).'.click()');

    $page->assertScript(measure(pillSelector(Status::Done), 'right').' <= 320');
});

test('the chosen status survives opening and closing a task', function (Closure $close) {
    $url = boardUrl();
    addTasks(Status::Done, 'Paint the shed');
    $page = visitOnPhone($url);

    $page->click(pillSelector(Status::Done));
    $page->click(columnSelector(Status::Done).' [data-slot="card"] a');
    $page->assertScript(element(DIALOG).' !== null');
    $close($page);

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(shownColumns(), 'done');

    // The first way of closing must not have forgotten it for the second.
    $page->click(columnSelector(Status::Done).' [data-slot="card"] a');
    $page->assertScript(element(DIALOG).' !== null');
    $page->back();

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(shownColumns(), 'done');
})->with([
    'close button' => [fn ($page) => $page->click(DIALOG.' > button:last-child')],
    'browser back' => [fn ($page) => $page->back()],
]);

test('another project\'s board opens on backlog', function () {
    $page = visitOnPhone(boardUrl());

    $page->click(pillSelector(Status::Done));
    $page->click('[data-sidebar="trigger"]');
    $page->click(DIALOG.' a[href$="/projects/GAR"]');

    $page->assertPathIs('/projects/GAR');
    $page->assertScript(shownColumns(), 'backlog');
});

test('holding a card and moving it reorders the status on screen', function () {
    $url = boardUrl();
    addTasks(Status::Todo, 'Paint the shed', 'Mow the lawn', 'Trim the hedge');
    $page = visitOnPhone($url);
    $page->click(pillSelector(Status::Todo));

    $result = $page->script(dragFirstCardByTouch(holdFor: 350, distance: 90));

    expect($result)->toBe(['wasDragging' => true, 'wasScrollAllowed' => false]);
    $page->assertScript(titlesIn(Status::Todo), 'Mow the lawn,Paint the shed,Trim the hedge');
    $page->wait(0.5)->refresh();
    $page->assertScript(titlesIn(Status::Todo), 'Mow the lawn,Paint the shed,Trim the hedge');
});

test('holding a card and letting go without moving it does not leave the page', function () {
    $url = boardUrl();
    addTasks(Status::Todo, 'Paint the shed');
    $page = visitOnPhone($url);
    $page->click(pillSelector(Status::Todo));
    $page->script('() => { window.isSamePage = true; }');

    $page->script(dragFirstCardByTouch(holdFor: 350, distance: 0));
    $page->wait(1);

    $page->assertScript('window.isSamePage', true);
    $page->assertScript(element(DIALOG).' === null');
});

test('swiping the list scrolls it without starting a drag', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed', 'Mow the lawn', 'Trim the hedge');
    $page = visitOnPhone($url);

    $result = $page->script(dragFirstCardByTouch(holdFor: 20, distance: 90));

    expect($result)->toBe(['wasDragging' => false, 'wasScrollAllowed' => true]);
    $page->assertScript(titlesIn(Status::Backlog), 'Paint the shed,Mow the lawn,Trim the hedge');
});

test('the keyboard cannot move a card to a status that is not on screen', function (string $key) {
    $url = boardUrl();
    addTasks(Status::Todo, 'Paint the shed');
    $page = visitOnPhone($url);
    $card = columnSelector(Status::Todo).' [data-slot="kanban-item"]';
    $page->click(pillSelector(Status::Todo));

    $page->keys($card, 'Space')->wait(0.2);
    $page->keys($card, $key)->wait(0.4);
    $page->keys($card, 'Space')->wait(0.4);

    $page->assertScript(titlesIn(Status::Todo), 'Paint the shed');
})->with(['ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight']);

test('a task is moved to another status from its dialog', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    $page = visitOnPhone($url);

    $page->click('[data-slot="card"] a');
    $page->click('#task-status');
    $page->click('[role="option"]:last-child');
    $page->assertScript(titlesIn(Status::Done), 'Paint the shed');
    $page->assertScript(element('[role="listbox"]').' === null');
    $page->click(DIALOG.' > button:last-child');

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(shownColumns(), 'backlog');
    // Its card is no longer on screen, so focus goes to the Status being looked at instead.
    $page->assertScript('document.activeElement === '.element(pillSelector(Status::Backlog)));
    $page->click(pillSelector(Status::Done));
    $page->assertScript(element(columnSelector(Status::Done).' [data-slot="card"]').'.checkVisibility()');
});

test('done\'s show all is above its cards on a phone', function () {
    $url = boardUrl();
    addTasks(Status::Done, 'Paint the shed', 'Mow the lawn');
    Task::query()->where('title', 'Mow the lawn')->update(['completed_at' => now()->subDays(15)]);
    $page = visitOnPhone($url);
    $showAll = columnSelector(Status::Done).' button[aria-pressed]';

    $page->assertScript(element($showAll).'.checkVisibility()', false);

    $page->click(pillSelector(Status::Done));

    $page->assertScript(measure($showAll, 'height'), 44);
    $page->assertScript(measure($showAll, 'bottom').' <= '.measure(columnSelector(Status::Done).' [data-slot="card"]', 'top'));

    $page->click($showAll);

    $page->assertScript(titlesIn(Status::Done), 'Paint the shed,Mow the lawn');
});

test('text typed in a column\'s field survives crossing to the phone layout and back', function () {
    $page = visit(boardUrl())->resize(1000, 800);
    $field = columnSelector(Status::Todo).' form input';

    $page->click(columnSelector(Status::Todo).' button[aria-label="Add task to Todo"]');
    $page->fill($field, 'Paint the shed');
    $page->resize(600, 800);

    $page->assertScript(element($field).'.checkVisibility()');
    $page->assertValue($field, 'Paint the shed');

    $page->resize(1000, 800);

    $page->assertValue($field, 'Paint the shed');
});

test('the header is the project\'s name and a menu button that opens the sidebar', function () {
    $page = visitOnPhone(boardUrl('Optigo Project Management'));
    $menu = 'main > header [data-sidebar="trigger"]';

    $page->assertScript(styleOf('main > header h1', 'fontSize'), '19px');
    $page->assertScript("Array.from(document.querySelectorAll('main > header :is(a, button)')).filter((control) => control.checkVisibility()).length", 1);
    $page->assertScript(measure($menu, 'height'), 44);
    $page->assertScript(measure($menu, 'left').' >= '.measure('main > header h1', 'right'));

    $page->click($menu);

    $page->assertSeeIn(DIALOG, 'Garden');
    $page->assertPresent(DIALOG.' a[href$="/projects/LONG/settings"]');
});

test('a long project name wraps beside the menu button on a phone', function (string $name) {
    $page = visitOnPhone(boardUrl($name), 320);

    $page->assertScript(measure('main > header h1', 'right').' <= '.measure('main > header [data-sidebar="trigger"]', 'left'));
    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
})->with([
    'words' => str_repeat('A long project name ', 6),
    'one word' => str_repeat('Longname', 14),
]);

test('new task stays at the bottom of the screen, and never covers the last card', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, ...array_map(fn (int $number): string => "Task {$number}", range(1, 20)));
    $page = visitOnPhone($url);

    $page->assertScript(measure(PHONE_NEW_TASK, 'height'), 44);
    $page->assertScript(measure(PHONE_NEW_TASK, 'bottom').' <= window.innerHeight - 18');
    $page->assertScript(measure(PHONE_NEW_TASK, 'top').' >= window.innerHeight - 80');

    $page->script('() => { window.scrollTo(0, document.documentElement.scrollHeight); }');

    $page->assertScript('window.scrollY > 0');
    $page->assertScript(measure(PHONE_NEW_TASK, 'bottom').' <= window.innerHeight - 18');
    $page->assertScript(measure('[data-slot="kanban-item"]:last-child', 'bottom').' <= '.element(PHONE_NEW_TASK).'.parentElement.getBoundingClientRect().top');
});

test('new task is at the bottom even when the status has no tasks', function () {
    $page = visitOnPhone(boardUrl());

    $page->assertScript('Math.round('.measure(PHONE_NEW_TASK, 'bottom').')', 844 - 18);
});

test('new task is the only button for adding a task on a phone', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    $page = visitOnPhone($url);

    $page->assertScript("Array.from(document.querySelectorAll('main button')).filter((button) => button.checkVisibility() && /new task|add task/i.test(button.getAttribute('aria-label') ?? button.innerText)).length", 1);

    $page->resize(768, 800);

    $page->assertScript(element(PHONE_NEW_TASK).'.checkVisibility()', false);
});

test('new task starts with the status on screen, so the task appears in the list', function () {
    $url = boardUrl();
    $page = visitOnPhone($url);

    $page->click(pillSelector(Status::InProgress));
    $page->click(PHONE_NEW_TASK);

    $page->assertSeeIn('#new-task-status', 'In Progress');

    $page->fill('#new-task-title', 'Paint the shed');
    $page->click(DIALOG_FOOTER.' button:last-child');

    $page->assertScript(element(DIALOG).' === null');
    $page->assertScript(shownColumns(), 'in_progress');
    $page->assertScript(titlesIn(Status::InProgress), 'Paint the shed');

    $page->click(pillSelector(Status::Backlog));
    $page->click(PHONE_NEW_TASK);

    $page->assertSeeIn('#new-task-status', 'Backlog');
});

test('a message does not cover the new task button on a phone', function (int $width) {
    $url = boardUrl();
    addTasks(Status::Backlog, 'Paint the shed');
    $page = visitOnPhone($url, $width);

    $page->click('[data-slot="card"] a');
    $page->click(DIALOG_FOOTER.' button');
    $page->assertSeeIn(DIALOG_FOOTER, 'Keep it');
    $page->click(DIALOG_FOOTER.' button:last-child');
    $page->assertSee('Task deleted.');
    $page->wait(0.6);

    $page->assertScript(measure('[data-sonner-toast]', 'bottom').' <= '.measure(PHONE_NEW_TASK, 'top'));
})->with([390, 700]);

test('the whole page is dimmed from the moment the menu opens', function (int $scrolledBy) {
    $page = visitOnPhone(boardUrl());
    addTasks(Status::Todo, ...array_map(fn (int $number): string => "Task {$number}", range(1, 20)));
    $page->refresh();
    $page->click(pillSelector(Status::Todo));
    $page->script("() => window.scrollTo(0, {$scrolledBy})");
    $page->assertScript('Math.round(window.scrollY)', $scrolledBy);

    $overlay = $page->script(<<<'JS'
        async () => {
            document.querySelector('main > header [data-sidebar="trigger"]').click();

            while (document.querySelector('[data-slot="sheet-overlay"]') === null) {
                await new Promise((resolve) => setTimeout(resolve));
            }

            const overlay = document.querySelector('[data-slot="sheet-overlay"]');
            const { left, top, right, bottom } = overlay.getBoundingClientRect();

            return {
                coversScreen: left <= 0 && top <= 0 && right >= innerWidth && bottom >= innerHeight,
                position: getComputedStyle(overlay).position,
            };
        }
        JS);

    // Safari on an iPhone fills the space behind the clock with the color of the first fixed element it finds there. That must be the
    // menu, so the overlay must not be fixed.
    expect($overlay)->toBe(['coversScreen' => true, 'position' => 'absolute']);

    $page->wait(0.6);
    $page->assertScript('Math.round(window.scrollY)', $scrolledBy);
    $page->script("() => { const target = document.elementFromPoint(350, 400); for (const type of ['pointerdown', 'pointerup', 'click']) target.dispatchEvent(new PointerEvent(type, { bubbles: true, cancelable: true, button: 0, pointerType: 'touch' })); }");
    $page->assertScript(element('[data-mobile="true"]').' === null');
})->with([0, 300]);

test('coming back from another page shows the chosen status, and the others can still be chosen', function () {
    $page = visitOnPhone(boardUrl());
    addTasks(Status::Todo, 'Paint the shed');
    $page->click(pillSelector(Status::Todo));
    $page->assertScript(shownColumns(), 'todo');

    $page->wait(0.5)->navigate(url('/robots.txt'));
    $page->back();

    $page->assertScript(shownColumns(), 'todo');
    $page->assertAttribute(pillSelector(Status::Todo), 'aria-pressed', 'true');
    $page->assertAttribute(pillSelector(Status::Backlog), 'aria-pressed', 'false');

    $page->click(pillSelector(Status::Backlog));

    $page->assertScript(shownColumns(), 'backlog');
});

test('tapping a link in the menu closes it', function (string $link, string $path) {
    $page = visitOnPhone(boardUrl());
    $page->click('main > header [data-sidebar="trigger"]');
    $page->wait(0.6);

    $page->click(DIALOG." {$link}");

    $page->assertScript(element('[data-mobile="true"]').' === null');
    $page->assertScript("window.location.pathname.endsWith('{$path}')");
    $page->assertScript('getComputedStyle(document.body).pointerEvents', 'auto');
})->with([
    'the project on screen' => ['a[href$="/projects/LONG"]', '/projects/LONG'],
    'project settings' => ['a[href$="/projects/LONG/settings"]', '/projects/LONG/settings'],
    'new project' => ['a[href$="/projects/create"]', '/projects/create'],
]);

test('choosing settings in the menu\'s user menu closes both', function () {
    $page = visitOnPhone(boardUrl());
    $page->click('main > header [data-sidebar="trigger"]');
    $page->wait(0.6);

    $page->click('[data-test="sidebar-menu-button"]');
    $page->assertScript(element('[data-mobile="true"]').' !== null');
    $page->click('[role="menu"] a[href$="/settings/profile"]');

    $page->assertScript("window.location.pathname.endsWith('/settings/profile')");
    $page->assertScript(element('[data-mobile="true"]').' === null');
    $page->assertScript(element('[role="menu"]').' === null');
    $page->assertScript('getComputedStyle(document.body).pointerEvents', 'auto');
});
