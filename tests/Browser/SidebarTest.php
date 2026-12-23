<?php

use App\Models\Project;
use App\Models\User;

const SIDEBAR = '[data-sidebar="sidebar"]';
const PROJECT_LINK = SIDEBAR.' a[href$="/projects/LONG"]';
const PROJECT_NAME = PROJECT_LINK.' > span:last-child';
const SETTINGS_LINK = SIDEBAR.' a[href$="/projects/LONG/settings"]';

/** Sign in as the Owner of two Projects, and return the URL of the first one's board. */
function boardUrl(string $projectName = 'A Project with a name much too long for the sidebar'): string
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

/** A script that reads how opaque the first element matching a selector is. */
function opacityOf(string $selector): string
{
    return 'getComputedStyle('.element($selector).').opacity';
}

test('the sidebar is flush to the page and 252px wide', function () {
    $page = visit(boardUrl());

    $page->assertScript(measure(SIDEBAR, 'left'), 0);
    $page->assertScript(measure('main', 'left'), 252);
    $page->assertScript(measure('main', 'top'), 0);
    $page->assertNoJavaScriptErrors();
});

test('a long project name is cut off with an ellipsis', function () {
    $page = visit(boardUrl());
    $name = element(PROJECT_NAME);

    $page->assertScript("getComputedStyle({$name}).textOverflow", 'ellipsis');
    $page->assertScript("{$name}.scrollWidth > {$name}.clientWidth");
    $page->assertScript(measure(PROJECT_LINK, 'height'), 32);
});

test('a project\'s name uses the space its settings link leaves while hidden', function () {
    $page = visit(boardUrl('Optigo Project Management'));
    $name = element(PROJECT_NAME);

    $page->assertScript("{$name}.scrollWidth <= {$name}.clientWidth");

    $page->hover(PROJECT_LINK);

    $page->assertScript(measure(PROJECT_NAME, 'right').' <= '.measure(SETTINGS_LINK, 'left'));
});

test('the sidebar collapses to icons, shortens the logo, and stays collapsed', function () {
    $page = visit(boardUrl());
    $visibleLogo = "Array.from(document.querySelectorAll('[data-sidebar=\"header\"] a [aria-hidden]')).map((part) => part.checkVisibility() ? part.innerText : '').join('')";

    $page->assertScript($visibleLogo, 'OptiGo. Tasks');

    $page->click('[data-sidebar="trigger"]');

    $page->assertScript($visibleLogo, 'O.');

    $page->refresh();

    $page->assertScript($visibleLogo, 'O.');
    $page->assertScript(measure(SIDEBAR, 'width').' < 60');
});

test('a project\'s settings link appears on hover', function () {
    $page = visit(boardUrl());

    $page->assertScript(opacityOf(SETTINGS_LINK), '0');

    $page->hover(PROJECT_LINK);

    $page->assertScript(opacityOf(SETTINGS_LINK), '1');

    $page->click(SETTINGS_LINK);

    $page->assertPathIs('/projects/LONG/settings');
});

test('a project\'s settings link appears on keyboard focus', function () {
    $page = visit(boardUrl());

    $page->keys(PROJECT_LINK, 'Tab');

    $page->assertScript('document.activeElement === '.element(SETTINGS_LINK));
    $page->assertScript(opacityOf(SETTINGS_LINK), '1');
});

test('a project\'s settings link is always visible, and easy to tap, on a touch screen', function () {
    $page = visit(boardUrl())->on()->iPadPro();

    $page->assertScript("matchMedia('(pointer: coarse)').matches");
    $page->assertScript(opacityOf(SETTINGS_LINK), '1');

    // The link is 20px wide, so this point is only on it if the area that takes a tap is larger.
    $page->assertScript('document.elementFromPoint('.measure(SETTINGS_LINK, 'left').' - 4, '.measure(SETTINGS_LINK, 'top').' + 10) === '.element(SETTINGS_LINK));
});

test('the user row opens its menu', function () {
    $page = visit(boardUrl());

    $page->assertDontSee('Log out');

    $page->click('@sidebar-menu-button');

    $page->assertSee('Log out');
});

test('the sidebar opens over the page on a phone', function () {
    $page = visit(boardUrl())->on()->mobile();

    $page->assertScript(measure('main', 'left'), 0);
    $page->assertNotPresent('[role="dialog"]');

    $page->click('[data-sidebar="trigger"]');

    $page->assertSeeIn('[role="dialog"]', 'Garden');
    $page->assertSeeIn('[role="dialog"]', 'OptiGo. Tasks');
    $page->assertScript(measure('main', 'left'), 0);
    $page->assertScript(opacityOf(SETTINGS_LINK), '1');
});
