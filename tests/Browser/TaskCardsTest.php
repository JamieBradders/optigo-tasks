<?php

use App\Enums\CategoryColor;
use App\Enums\Status;
use App\Models\Category;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

const CARD = '[data-slot="card"]';
const CATEGORY_CHIP = '[data-slot="category-chip"]';
const ASSIGNEE_AVATARS = '[data-slot="assignee-avatars"]';

/**
 * Add a Task to the Todo column of the board that boardUrl() made.
 *
 * @param  array<string, CategoryColor>  $categories  Each Category's colour, by its name.
 * @param  list<string>  $assignees  The Assignees' names.
 */
function addTaskCard(string $title, array $categories = [], array $assignees = []): Task
{
    $project = Project::query()->where('key', 'LONG')->sole();
    $task = Task::factory()->for($project)->create(['title' => $title, 'status' => Status::Todo]);

    foreach ($categories as $name => $color) {
        $task->categories()->attach(Category::factory()->for($project)->create(['name' => $name, 'color' => $color]));
    }

    foreach ($assignees as $name) {
        $task->assignees()->attach(User::factory()->create(['name' => $name]));
    }

    return $task;
}

/** A script that picks the first card up with the mouse, moves it a little, and keeps hold of it. */
function pickUpFirstCard(): string
{
    $card = element('[data-slot="kanban-item"]');

    return <<<JS
        async () => {
            const card = {$card};
            const { left, top } = card.getBoundingClientRect();

            for (const [type, target, distance] of [['mousedown', card, 0], ['mousemove', document, 20], ['mousemove', document, 40]]) {
                target.dispatchEvent(new MouseEvent(type, {
                    bubbles: true,
                    cancelable: true,
                    button: 0,
                    clientX: left + 20 + distance,
                    clientY: top + 10 + distance,
                }));
                await new Promise((resolve) => setTimeout(resolve, 50));
            }
        }
        JS;
}

test('a card has a fine shadow for its edge, which darkens on hover', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed');
    $page = visit($url);

    $page->assertScript(styleOf(CARD, 'borderTopWidth'), '0px');
    $page->assertScript(styleOf(CARD, 'borderRadius'), '7px');
    $page->assertScript(styleOf(CARD, 'boxShadow').".includes('rgba(36, 36, 34, 0.08) 0px 0px 0px 1px')");

    $page->hover(CARD);

    $page->assertScript(styleOf(CARD, 'boxShadow').".includes('rgba(36, 36, 34, 0.16) 0px 0px 0px 1px')");
    $page->assertScript(styleOf(CARD, 'backgroundColor'), 'rgb(252, 252, 251)');
});

test('a card\'s title is 14px and medium weight', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed');
    $page = visit($url);

    $page->assertScript(styleOf(CARD.' a', 'fontSize'), '14px');
    $page->assertScript(styleOf(CARD.' a', 'fontWeight'), '500');
});

test('a card\'s categories and assignees share its last row, with the avatars at the far right', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed', ['Bug' => CategoryColor::Orange], ['Ann Lee']);
    $page = visit($url);

    $page->assertScript(measure(CATEGORY_CHIP, 'left').' - '.measure(CARD, 'left'), 12);
    $page->assertScript(measure(CARD, 'right').' - '.measure(ASSIGNEE_AVATARS, 'right'), 12);
    $page->assertScript('Math.abs('.measure(CATEGORY_CHIP, 'bottom').' - '.measure(ASSIGNEE_AVATARS, 'bottom').') <= 1');
});

test('the avatars stay at the far right when a card has no categories', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed', assignees: ['Ann Lee']);
    $page = visit($url);

    $page->assertScript(measure(CARD, 'right').' - '.measure(ASSIGNEE_AVATARS, 'right'), 12);
});

test('a card without categories or assignees ends at its title', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed');
    $page = visit($url);

    $page->assertScript(element(CARD).'.lastElementChild === '.element(CARD.' a'));
});

test('many categories wrap, and a long one is cut off, without moving the avatars', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed', [
        'A category whose name is far too long for a card' => CategoryColor::Red,
        'Bug' => CategoryColor::Orange,
        'Design' => CategoryColor::Sky,
        'Feature' => CategoryColor::Amber,
        'Research' => CategoryColor::Teal,
    ], ['Ann Lee', 'Bob Ray', 'Cat Poe', 'Dan Fox']);
    $page = visit($url)->resize(1000, 800);
    $longName = CATEGORY_CHIP.' > span';

    $page->assertScript('new Set(Array.from(document.querySelectorAll(\''.CATEGORY_CHIP.'\')).map((chip) => chip.getBoundingClientRect().top)).size > 1');
    $page->assertScript(element($longName).'.scrollWidth > '.element($longName).'.clientWidth');
    $page->assertScript(styleOf($longName, 'textOverflow'), 'ellipsis');
    $page->assertScript('Math.max(...Array.from(document.querySelectorAll(\''.CATEGORY_CHIP.'\')).map((chip) => chip.getBoundingClientRect().right)) <= '.measure(ASSIGNEE_AVATARS, 'left'));
    $page->assertScript(measure(CARD, 'right').' - '.measure(ASSIGNEE_AVATARS, 'right'), 12);
    $page->assertScript(measure(CARD, 'bottom').' - '.measure(ASSIGNEE_AVATARS, 'bottom'), 10);
});

test('up to three avatars overlap, followed by how many more assignees there are', function (array $names, string $shown) {
    $url = boardUrl();
    addTaskCard('Paint the shed', assignees: $names);
    $page = visit($url);
    $avatars = 'Array.from('.element(ASSIGNEE_AVATARS).'.children)';

    $page->assertScript("{$avatars}.map((avatar) => avatar.innerText).join()", $shown);
    $page->assertScript("{$avatars}.every((avatar) => avatar.offsetWidth === 22 && avatar.offsetHeight === 22)");
    $page->assertScript("{$avatars}.every((avatar, index, all) => index === 0 || avatar.getBoundingClientRect().left < all[index - 1].getBoundingClientRect().right)");
})->with([
    'one' => [['Ann Lee'], 'AL'],
    'three' => [['Ann Lee', 'Bob Ray', 'Cat Poe'], 'AL,BR,CP'],
    'four' => [['Ann Lee', 'Bob Ray', 'Cat Poe', 'Dan Fox'], 'AL,BR,CP,+1'],
    'five' => [['Ann Lee', 'Bob Ray', 'Cat Poe', 'Dan Fox', 'Eve Kay'], 'AL,BR,CP,+2'],
]);

test('overlapping avatars do not cover each other\'s initials', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed', assignees: ['Ann Lee', 'Bob Ray', 'Cat Poe', 'Dan Fox', 'Eve Kay']);
    $page = visit($url);

    // Each avatar starts after the text of the one before it, and "+N" is on top like the avatars.
    $page->assertScript(<<<'JS'
        () => {
            const avatars = Array.from(document.querySelector('[data-slot="assignee-avatars"]').children);
            const textBox = (avatar) => {
                const range = document.createRange();
                range.selectNodeContents(avatar.querySelector('[data-slot="avatar-fallback"]') ?? avatar);

                return range.getBoundingClientRect();
            };

            return avatars.slice(1).every((avatar, index) => textBox(avatars[index]).right <= avatar.getBoundingClientRect().left)
                && getComputedStyle(avatars.at(-1)).position === 'relative';
        }
        JS);
});

test('each category colour has its own soft background and dark text', function (CategoryColor $color, string $background, string $text) {
    $url = boardUrl();
    addTaskCard('Paint the shed', ['Bug' => $color]);
    $page = visit($url);

    $page->assertScript(styleOf(CATEGORY_CHIP, 'backgroundColor'), $background);
    $page->assertScript(styleOf(CATEGORY_CHIP, 'color'), $text);
})->with([
    'amber' => [CategoryColor::Amber, 'rgb(249, 239, 210)', 'rgb(107, 80, 18)'],
    'red' => [CategoryColor::Red, 'rgb(250, 229, 228)', 'rgb(138, 50, 48)'],
    'orange' => [CategoryColor::Orange, 'rgb(250, 231, 217)', 'rgb(133, 69, 26)'],
    'green' => [CategoryColor::Green, 'rgb(219, 236, 223)', 'rgb(42, 91, 61)'],
    'blue' => [CategoryColor::Blue, 'rgb(217, 231, 245)', 'rgb(36, 82, 126)'],
    'violet' => [CategoryColor::Violet, 'rgb(232, 225, 241)', 'rgb(89, 64, 122)'],
    'gray' => [CategoryColor::Gray, 'rgb(231, 230, 226)', 'rgb(85, 84, 79)'],
    'teal' => [CategoryColor::Teal, 'rgb(214, 236, 233)', 'rgb(31, 90, 85)'],
    'sky' => [CategoryColor::Sky, 'rgb(218, 237, 245)', 'rgb(31, 85, 111)'],
    'pink' => [CategoryColor::Pink, 'rgb(248, 227, 236)', 'rgb(134, 50, 79)'],
]);

test('a category tag looks the same on a card, in the task dialog and in the project\'s settings', function (Closure $urlOf, string $within) {
    boardUrl();
    $task = addTaskCard('Paint the shed', ['Bug' => CategoryColor::Amber]);
    $page = visit($urlOf($task));
    $chip = "{$within} ".CATEGORY_CHIP;

    $page->assertScript(element($chip).'.innerText', 'Bug');
    $page->assertScript(styleOf($chip, 'backgroundColor'), 'rgb(249, 239, 210)');
    $page->assertScript(styleOf($chip, 'color'), 'rgb(107, 80, 18)');
    $page->assertScript(styleOf($chip, 'borderRadius'), '4px');
    $page->assertScript(styleOf($chip, 'fontSize'), '12px');
    $page->assertScript(styleOf($chip, 'fontWeight'), '500');
    $page->assertScript(styleOf($chip, 'height'), '20px');
})->with([
    'card' => [fn (Task $task): string => route('projects.show', $task->project), CARD],
    'dialog' => [fn (Task $task): string => route('projects.tasks.show', [$task->project, $task]), '[role="dialog"]'],
    'settings' => [fn (Task $task): string => route('projects.categories.index', $task->project), 'main'],
]);

test('a long category is cut off in the task dialog on a phone', function () {
    boardUrl();
    $task = addTaskCard('Paint the shed', ['Wednesday maintenance and seasonal garden projects' => CategoryColor::Amber]);
    $page = visit(route('projects.tasks.show', [$task->project, $task]))->resize(375, 800);

    $page->assertScript(measure('[role="dialog"] '.CATEGORY_CHIP, 'right').' <= '.measure('[role="dialog"]', 'right').' - 16');
});

test('clicking anywhere on a card opens the task', function (string $target) {
    $url = boardUrl();
    addTaskCard('Paint the shed', ['Bug' => CategoryColor::Orange], ['Ann Lee']);
    $page = visit($url);

    $page->script("() => { const { left, top, width, height } = document.querySelector('{$target}').getBoundingClientRect(); document.elementFromPoint(left + width / 2, top + height / 2).click(); }");

    $page->assertScript(element('[role="dialog"]').'?.innerText.includes(\'LONG-1\')');
})->with([
    'identifier' => CARD.' > span',
    'title' => CARD.' a',
    'category' => CATEGORY_CHIP,
    'avatar' => ASSIGNEE_AVATARS.' > *',
]);

test('the card shown while dragging looks like the card on the board', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed', ['Bug' => CategoryColor::Orange], ['Ann Lee']);
    $page = visit($url);
    $dragged = 'body > div:not(#app) '.CARD;

    $page->script(pickUpFirstCard());

    $page->assertScript(element($dragged).'.innerText.includes(\'Paint the shed\')');
    $page->assertScript(styleOf($dragged, 'borderTopWidth'), '0px');
    $page->assertScript(styleOf($dragged, 'borderRadius'), '7px');
    $page->assertScript(styleOf($dragged, 'boxShadow').".includes('0px 0px 0px 1px')");
    $page->assertScript('Math.round('.measure($dragged, 'height').')', 92);
    $page->assertScript(element("{$dragged} ".CATEGORY_CHIP).'.innerText', 'Bug');
    $page->assertScript(element("{$dragged} ".ASSIGNEE_AVATARS).'.innerText', 'AL');
});

test('screen readers hear a card\'s identifier, title, categories and assignees', function () {
    $url = boardUrl();
    addTaskCard('Paint the shed', ['Bug' => CategoryColor::Orange, 'Design' => CategoryColor::Red], ['Ann Lee', 'Bob Ray']);
    $page = visit($url);

    $page->assertAttribute('[data-slot="kanban-item"]', 'aria-label', 'LONG-1: Paint the shed, categories Bug, Design, assigned to Ann Lee, Bob Ray');
    $page->assertAttribute(ASSIGNEE_AVATARS, 'aria-hidden', 'true');
});
