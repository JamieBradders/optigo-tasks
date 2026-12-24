<?php

use App\Enums\CategoryColor;
use App\Models\Category;
use App\Models\Project;
use App\Models\Task;

const NAME_FIELD = 'main input[aria-label="Category name"]';
const RENAME_FIELD = 'main input[aria-label="New name for Bug"]';

/** The Categories tab of a Project with the Categories given, as each one's colour by its name. */
function categoriesUrl(CategoryColor ...$categories): string
{
    $url = settingsUrl('categories');

    foreach ($categories as $name => $color) {
        Category::factory()->for(Project::query()->where('key', 'LONG')->sole())->create(['name' => $name, 'color' => $color]);
    }

    return $url;
}

/** A selector for the control that chooses a Category's colour. */
function colourOf(string $name): string
{
    return "main button[aria-label=\"Colour of {$name}\"]";
}

/** A selector for a colour in the open list. */
function colourOption(string $label): string
{
    return "[role=\"option\"]:has-text(\"{$label}\")";
}

test('categories are listed by name, each as its tag with its colour', function () {
    $page = visitSettings(categoriesUrl(Watson: CategoryColor::Red, Broadway: CategoryColor::Gray));

    $page->assertScript(ROWS, 'Broadway Grey|Watson Red');
    $page->assertScript("Array.from(document.querySelectorAll('main tbody th [data-slot=\"category-chip\"]')).map((chip) => chip.innerText).join()", 'Broadway,Watson');
    $page->assertNoJavaScriptErrors();
});

test('a colour is shown as the design\'s dot', function (CategoryColor $color, string $dot) {
    $page = visitSettings(categoriesUrl(Bug: $color));

    $page->assertScript(styleOf(colourOf('Bug').' span[aria-hidden]', 'backgroundColor'), $dot);
})->with([
    'red' => [CategoryColor::Red, 'rgb(217, 87, 78)'],
    'orange' => [CategoryColor::Orange, 'rgb(222, 130, 64)'],
    'amber' => [CategoryColor::Amber, 'rgb(209, 161, 38)'],
    'green' => [CategoryColor::Green, 'rgb(94, 159, 120)'],
    'sky' => [CategoryColor::Sky, 'rgb(74, 155, 212)'],
    'violet' => [CategoryColor::Violet, 'rgb(154, 124, 191)'],
    'pink' => [CategoryColor::Pink, 'rgb(213, 106, 159)'],
    'gray' => [CategoryColor::Gray, 'rgb(142, 141, 136)'],
]);

test('the form for a category opens in place of its button, and cancel puts it back', function () {
    $page = visitSettings(categoriesUrl());

    $page->assertNotPresent('main > * table')->assertNotPresent(NAME_FIELD);
    $page->press('New category');

    $page->assertScript('document.activeElement === '.element(NAME_FIELD));
    $page->assertDontSee('New category');

    $page->press('Cancel');

    $page->assertNotPresent(NAME_FIELD);
    $page->assertScript('document.activeElement.innerText.trim()', 'New category');
});

test('adding a category starts from the palette\'s next colour, and closes the form', function () {
    $page = visitSettings(categoriesUrl(Bug: CategoryColor::Red));

    $page->press('New category');
    $page->assertSeeIn('main form button[aria-label="Colour"]', 'Orange');
    $page->click('main form button[aria-label="Colour"]');
    $page->click(colourOption('Teal'));
    $page->fill(NAME_FIELD, 'Personal');
    $page->press('Add category');

    $page->assertScript(ROWS, 'Bug Red|Personal Teal');
    $page->assertNotPresent(NAME_FIELD);
    $page->assertPathIs('/projects/LONG/settings/categories');
});

test('a category the server refuses keeps the form open, with the error below the field', function () {
    $page = visitSettings(categoriesUrl(Bug: CategoryColor::Red));

    $page->press('New category');
    $page->fill(NAME_FIELD, 'bug');
    $page->press('Add category');

    $page->assertSeeIn('main > * form', 'This project already has a category called bug.');
    $page->assertValue(NAME_FIELD, 'bug');
    $page->assertAttribute(NAME_FIELD, 'aria-invalid', 'true');
});

test('a category is renamed in its row, from its menu', function () {
    $page = visitSettings(categoriesUrl(Bug: CategoryColor::Red));

    $page->click(actionsFor('Bug'));
    $page->click(menuItem('Rename'));

    $page->assertNotPresent(MENU);
    $page->assertScript('document.activeElement === '.element(RENAME_FIELD));
    $page->assertValue(RENAME_FIELD, 'Bug');

    $page->fill(RENAME_FIELD, 'Defect');
    $page->press('Save');

    $page->assertScript(ROWS, 'Defect Red');
    $page->assertScript('document.activeElement === '.element(actionsFor('Defect')));
});

test('renaming can be abandoned, which forgets what was typed', function (string $how) {
    $page = visitSettings(categoriesUrl(Bug: CategoryColor::Red));
    $page->click(actionsFor('Bug'));
    $page->click(menuItem('Rename'));
    $page->assertScript('document.activeElement === '.element(RENAME_FIELD));
    $page->fill(RENAME_FIELD, 'Defect');

    if ($how === 'escape') {
        $page->keys(RENAME_FIELD, 'Escape');
    } else {
        $page->click(actionsFor('Bug'));
        $page->click(menuItem('Cancel renaming'));
    }

    $page->assertNotPresent(RENAME_FIELD);
    $page->assertScript(ROWS, 'Bug Red');
    $page->assertScript('document.activeElement === '.element(actionsFor('Bug')));

    $page->click(actionsFor('Bug'));
    $page->click(menuItem('Rename'));
    $page->assertValue(RENAME_FIELD, 'Bug');
})->with(['escape', 'menu']);

test('a name the server refuses keeps the row open, with the error below the field', function () {
    $page = visitSettings(categoriesUrl(Bug: CategoryColor::Red, Feature: CategoryColor::Sky));

    $page->click(actionsFor('Bug'));
    $page->click(menuItem('Rename'));
    $page->fill(RENAME_FIELD, 'feature');
    $page->press('Save');

    $page->assertSeeIn('main > * tbody', 'This project already has a category called feature.');
    $page->assertValue(RENAME_FIELD, 'feature');
});

test('choosing a colour in the row saves it, without giving up a rename', function () {
    $page = visitSettings(categoriesUrl(Bug: CategoryColor::Red));
    $page->click(actionsFor('Bug'));
    $page->click(menuItem('Rename'));
    $page->fill(RENAME_FIELD, 'Defect');

    $page->click(colourOf('Bug'));
    $page->click(colourOption('Sky'));

    $page->assertSeeIn(colourOf('Bug'), 'Sky');
    $page->assertValue(RENAME_FIELD, 'Defect');
    $page->press('Save');

    $page->assertScript(ROWS, 'Defect Sky');
});

test('a category is deleted from its menu after confirming, and its tasks stay', function () {
    $url = categoriesUrl(Bug: CategoryColor::Red);
    $task = Task::factory()->for(Project::query()->where('key', 'LONG')->sole())->hasAttached(Category::query()->sole())->create();
    $page = visitSettings($url);

    $page->click(actionsFor('Bug'));
    $page->click(menuItem('Delete'));

    $page->assertSeeIn(DIALOG, 'Delete the Bug category?')->assertSeeIn(DIALOG, 'The tasks themselves stay.');
    $page->assertScript('document.activeElement.innerText', 'Cancel');

    $page->click(DIALOG.' button[type="submit"]');

    $page->assertNotPresent('main > * table');
    $page->assertScript('getComputedStyle(document.body).pointerEvents', 'auto');
    expect($task->fresh())->not->toBeNull();
});

test('other members can manage the categories too', function () {
    $url = categoriesUrl(Bug: CategoryColor::Red);
    actingAsMember();
    $page = visitSettings($url);

    $page->assertSee('New category')->assertPresent(actionsFor('Bug'))->assertPresent(colourOf('Bug'));
});

test('the categories fit a phone, with controls that are easy to tap', function () {
    $url = categoriesUrl(...[str_repeat('Long', 12) => CategoryColor::Orange, 'Bug' => CategoryColor::Violet]);
    $page = visitSettings($url, onPhone: true);
    $page->click(actionsFor('Bug'));
    $page->click(menuItem('Rename'));
    $page->assertPresent(RENAME_FIELD);
    $page->press('New category');

    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->assertScript(measure('main table', 'right').' <= window.innerWidth');
    $page->assertScript("Array.from(document.querySelectorAll('main td button')).every((control) => control.scrollWidth <= control.clientWidth && control.getBoundingClientRect().right <= control.closest('tr').getBoundingClientRect().right)");
    $page->assertScript(measure(colourOf('Bug'), 'right').' <= '.measure(actionsFor('Bug'), 'left'));
    $page->assertScript("Array.from(document.querySelectorAll('main table button, main table input, main form input, main form button')).every((control) => control.getBoundingClientRect().height >= 44)");
});
