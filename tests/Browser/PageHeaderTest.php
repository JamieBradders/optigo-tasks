<?php

const HEADER = 'main > header';
const TITLE = HEADER.' h1';
const NEW_TASK = HEADER.' button[aria-keyshortcuts="C"]';

test('the project\'s name is the board\'s one main heading', function () {
    $page = visit(boardUrl('Optigo Project Management'));

    $page->assertScript("Array.from(document.querySelectorAll('h1')).map((heading) => heading.innerText).join()", 'Optigo Project Management');
    $page->assertScript('getComputedStyle('.element(TITLE).').fontSize', '22px');
    $page->assertScript('getComputedStyle('.element(TITLE).').fontWeight', '600');
    $page->assertNotPresent(HEADER.' nav');
    $page->assertNoJavaScriptErrors();
});

test('the board starts level with its header, with no line between them', function () {
    $page = visit(boardUrl());

    $page->assertScript('getComputedStyle('.element(HEADER).').padding', '24px 32px 20px');
    $page->assertScript('getComputedStyle('.element(HEADER).').borderBottomWidth', '0px');
    $page->assertScript(measure('[data-slot="kanban-column"]', 'left').' - '.measure('main', 'left'), 32);
    $page->assertScript(measure('[data-slot="kanban-column"]', 'top').' === '.measure(HEADER, 'bottom'));
});

test('a long project name does not push the buttons off the screen', function (string $name, int $width) {
    $page = visit(boardUrl($name))->resize($width, 800);

    $page->assertScript(measure(NEW_TASK, 'right').' <= window.innerWidth');
    $page->assertScript(measure(TITLE, 'right').' <= '.measure(HEADER.' a[href$="#categories"]', 'left'));
    $page->assertScript(element(TITLE).'.scrollWidth <= '.element(TITLE).'.clientWidth');
})->with([
    'words' => str_repeat('A long project name ', 6),
    'one word' => str_repeat('Longname', 14),
])->with([1280, 800, 390]);

test('categories opens the categories section of the project\'s settings', function () {
    $page = visit(boardUrl());

    $page->click(HEADER.' a[href$="#categories"]');

    $page->assertPathIs('/projects/LONG/settings')->assertFragmentIs('categories');
    $page->assertScript(measure('#categories', 'top').' < window.innerHeight');
    $page->assertNotPresent(TITLE);
    $page->assertSeeIn(HEADER.' nav', 'Settings');
});

test('new task has its shortcut in a tooltip', function () {
    $page = visit(boardUrl());

    $page->assertScript(element(NEW_TASK).'.innerText.trim()', 'New task');

    $page->hover(NEW_TASK);

    $page->assertSeeIn('[data-slot="tooltip-content"]', 'Shortcut: C');
});

test('new task opens its dialog', function () {
    $page = visit(boardUrl());

    $page->click(NEW_TASK);

    $page->assertSeeIn('[role="dialog"]', 'Create task');
});

test('pressing C opens the new task dialog', function () {
    $page = visit(boardUrl());

    $page->keys(TITLE, 'c');

    $page->assertSeeIn('[role="dialog"]', 'Create task');
});

test('breadcrumbs are separated by a slash', function () {
    $page = visit(boardUrl('Garden shed').'/settings');

    $page->assertScript(element(HEADER.' nav').'.textContent', 'Garden shed/Settings');
});
