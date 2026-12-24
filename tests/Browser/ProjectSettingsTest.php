<?php

use App\Models\Category;
use App\Models\Project;

const TABS = 'nav[aria-label="Project settings"]';
const KEY_WARNING = 'This changes every task number in the project, and existing links to tasks will stop working.';

test('settings opens on the general tab, under one main heading', function () {
    $page = visitSettings(settingsUrl());

    $page->assertScript("Array.from(document.querySelectorAll('h1')).map((heading) => heading.innerText).join()", 'Project settings');
    $page->assertScript(styleOf('h1', 'fontSize'), '28px');
    $page->assertScript(element(CURRENT_TAB).'.innerText', 'General');
    $page->assertValue('#name', 'Optigo');
    $page->assertNoJavaScriptErrors();
});

test('each tab has its own address and survives a reload', function (string $tab, string $path) {
    $url = settingsUrl();
    Category::factory()->for(Project::query()->where('key', 'LONG')->sole())->count(3)->create();
    $page = visitSettings($url);

    $page->click(TABS." a[href$=\"{$path}\"]");

    $page->assertPathIs($path);
    $page->assertScript(element(CURRENT_TAB).'.innerText.replace(/\s+/g, " ")', $tab);

    $page->refresh();

    $page->assertScript(element(CURRENT_TAB).'.innerText.replace(/\s+/g, " ")', $tab);
    $page->assertNoJavaScriptErrors();
})->with([
    ['Members 1', '/projects/LONG/settings/members'],
    ['Categories 3', '/projects/LONG/settings/categories'],
]);

test('the settings are a centred column, 760px wide', function () {
    $page = visitSettings(settingsUrl())->resize(1440, 900);

    $page->assertScript(measure(TABS, 'width'), 760);
    $page->assertScript('Math.abs(('.measure(TABS, 'left').' - '.measure('main', 'left').') - ('.measure('main', 'right').' - '.measure(TABS, 'right').')) <= 1');
});

test('cancel and save changes appear only once something has changed', function () {
    $page = visitSettings(settingsUrl());

    $page->assertDontSee('Save changes')->assertDontSee('Cancel');

    $page->fill('#name', 'Garden shed');

    $page->assertSee('Save changes');

    $page->press('Cancel');

    $page->assertValue('#name', 'Optigo');
    $page->assertDontSee('Save changes')->assertDontSee('Cancel');
});

test('renaming the project saves it and puts the buttons away', function () {
    $page = visitSettings(settingsUrl());

    $page->fill('#name', 'Garden shed');
    $page->press('Save changes');

    $page->assertSeeIn('main > header nav', 'Garden shed');
    $page->assertDontSee('Save changes');
    expect(Project::query()->where('key', 'LONG')->sole()->name)->toBe('Garden shed');
});

test('changing the key warns beside it, shows an example, and saves without asking again', function () {
    $page = visitSettings(settingsUrl());

    $page->assertSee('Looks like LONG-12')->assertDontSee(KEY_WARNING);

    $page->fill('#key', 'home');

    $page->assertValue('#key', 'HOME');
    $page->assertSee('Looks like HOME-12')->assertSee(KEY_WARNING);

    $page->press('Save changes');

    $page->assertPathIs('/projects/HOME/settings');
    $page->assertDontSee(KEY_WARNING)->assertDontSee('Save changes');
    expect(Project::query()->where('key', 'HOME')->exists())->toBeTrue();
});

test('a key the server refuses shows its error below the field', function () {
    $page = visitSettings(settingsUrl());

    $page->fill('#key', 'GAR');
    $page->press('Save changes');

    $page->assertSee('Another project already uses this key.');
    $page->assertScript(element('#key').'.getAttribute("aria-invalid")', 'true');
    $page->assertScript(styleOf('#key-error', 'color'), 'rgb(179, 47, 37)');

    $page->press('Cancel');

    $page->assertDontSee('Another project already uses this key.');
});

test('deleting the project asks for its name, with focus on cancel first', function () {
    $page = visitSettings(settingsUrl());

    $page->assertDontSee('Warning');
    $page->click('main button:text-is("Delete project")');

    $page->assertSeeIn(DIALOG, 'Delete Optigo?');
    $page->assertScript('document.activeElement.innerText', 'Cancel');
    $page->assertScript(measure(DIALOG, 'width'), 420);
    $page->assertScript(element(DIALOG.' button[type="submit"]').'.disabled');

    $page->fill('#confirm-name', 'Optigo');
    $page->click(DIALOG.' button[type="submit"]');

    $page->assertPathIsNot('/projects/LONG/settings');
    expect(Project::query()->where('key', 'LONG')->exists())->toBeFalse();
});

test('other members see the general settings but no controls', function () {
    $url = settingsUrl();
    actingAsMember();
    $page = visitSettings($url);

    $page->assertSee('Jo Bloggs')->assertSee('LONG');
    $page->assertNotPresent('#name')->assertNotPresent('#key');
    $page->assertDontSee('Delete project')->assertDontSee('Save changes');
});

test('a field\'s border stands out from the page', function (string $scheme) {
    $page = visitSettings(settingsUrl());
    useScheme($page, $scheme);

    $page->assertScript(contrastBetween(styleOf('#name', 'borderColor'), styleOf('body', 'backgroundColor')).' >= 3');
})->with(['light', 'dark']);

test('the general settings stack on a phone, with controls that are easy to tap', function () {
    $page = visitSettings(settingsUrl(), onPhone: true);
    $page->fill('#name', 'Garden shed');

    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->assertScript(measure('#name', 'top').' > '.measure('label[for="name"]', 'bottom'));
    $page->assertScript("Array.from(document.querySelectorAll('main nav[aria-label=\"Project settings\"] a, main form input, main form button')).every((control) => control.getBoundingClientRect().height >= 44)");
});

test('changing your mind about deleting the project returns focus to its button', function () {
    $page = visitSettings(settingsUrl());

    $page->click('main button:text-is("Delete project")');
    $page->click(DIALOG.' button[type="button"]');

    $page->assertNotPresent(DIALOG);
    $page->assertScript('document.activeElement.innerText', 'Delete project');
});
