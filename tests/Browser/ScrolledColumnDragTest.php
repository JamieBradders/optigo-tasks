<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;

/** The title of the Task that these tests drag. */
const DRAGGED_TASK = 'Paint the shed';

/** A script that scrolls a Status's cards to a distance from the top. */
function scrollCardsTo(Status $status, int $distance): string
{
    return '() => { '.element(cardsSelector($status)).".scrollTop = {$distance}; }";
}

/** A script that finds the card being dragged, or that was. */
function draggedCard(): string
{
    return "Array.from(document.querySelectorAll('[data-slot=\"kanban-item\"]')).find((item) => item.innerText.includes('".DRAGGED_TASK."'))";
}

/** A script that says whether the whole of the dragged Task's card is on show in a Status's column, give or take a pixel. */
function isDraggedCardInView(Status $status): string
{
    $card = draggedCard();
    $cards = element(cardsSelector($status));

    return <<<JS
        (() => {
            const card = {$card}.getBoundingClientRect();
            const cards = {$cards}.getBoundingClientRect();

            return {$cards}.contains({$card}) && card.top >= cards.top - 1 && card.bottom <= cards.bottom + 1;
        })()
        JS;
}

/** A script that notes which other cards a Status's column shows the whole of when the dragged card is dropped. */
function noteCardsShownAtDrop(Status $status): string
{
    $cards = element(cardsSelector($status));
    $dragged = DRAGGED_TASK;

    return <<<JS
        () => window.addEventListener('mouseup', () => {
            const { top, bottom } = {$cards}.getBoundingClientRect();

            window.cardsShownAtDrop = Array.from({$cards}.children)
                .filter((card) => card.getBoundingClientRect().top >= top - 1 && card.getBoundingClientRect().bottom <= bottom + 1)
                .map((card) => card.querySelector('a').innerText)
                .filter((title) => title !== '{$dragged}');
        }, { capture: true, once: true })
        JS;
}

/** End a Status's column with a Task. Any column but Todo, which these tests fill themselves, first gets a few others to go above it. */
function addLastTask(Status $status, string $title): void
{
    $project = Project::query()->where('key', 'LONG')->sole();

    // A column only scrolls the way the card has moved, so the card has to start low down.
    if ($status !== Status::Todo) {
        addTasks($status, 'Mow the lawn', 'Trim the hedge', 'Water the roses');
    }

    Task::factory()->for($project)->create(['title' => $title, 'status' => $status, 'position' => 100]);
}

/** A script that presses a key on the focused card, then waits for the board to settle. */
function pressDragKey(string $code): string
{
    return "async () => { document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { code: '{$code}', key: '{$code}', bubbles: true, cancelable: true })); await new Promise((resolve) => setTimeout(resolve, 450)); }";
}

/** A script that says whether a Status's cards are scrolled as far as they go, up or down. */
function isScrolledTo(string $end, Status $status): string
{
    $cards = element(cardsSelector($status));

    return $end === 'top'
        ? "{$cards}.scrollTop <= 0"
        : "{$cards}.scrollTop + {$cards}.clientHeight >= {$cards}.scrollHeight - 1";
}

test('holding a card near the bottom of a column scrolls it, so the card can go last', function (Status $from) {
    $url = boardUrl();
    addTasks($from, DRAGGED_TASK);
    addTasks(Status::Todo, ...manyTitles());
    $page = visit($url)->resize(1440, 800);

    $page->script(dragCard(
        draggedCard(),
        Status::Todo,
        measure(cardsSelector(Status::Todo), 'bottom').' - 10',
        holdUntil: isScrolledTo('bottom', Status::Todo),
    ));

    $page->assertScript(titlesIn(Status::Todo).".endsWith('Task 30,".DRAGGED_TASK."')");
    $page->assertScript(isDraggedCardInView(Status::Todo));
    $page->refresh();
    $page->assertScript(titlesIn(Status::Todo).".endsWith('Task 30,".DRAGGED_TASK."')");
})->with([
    'from the top of the same column' => [Status::Todo],
    'from another column' => [Status::Backlog],
]);

test('holding a card near the top of a scrolled column scrolls it back, so the card can go first', function (Status $from) {
    $url = boardUrl();
    addTasks(Status::Todo, ...manyTitles());
    addLastTask($from, DRAGGED_TASK);
    $page = visit($url)->resize(1440, 800);
    $page->script(scrollCardsTo(Status::Todo, 5000));

    $page->script(dragCard(
        draggedCard(),
        Status::Todo,
        measure(cardsSelector(Status::Todo), 'top').' + 10',
        holdUntil: isScrolledTo('top', Status::Todo),
    ));

    $page->assertScript(titlesIn(Status::Todo).".startsWith('".DRAGGED_TASK.",Task 1,')");
    $page->assertScript(isDraggedCardInView(Status::Todo));
    $page->refresh();
    $page->assertScript(titlesIn(Status::Todo).".startsWith('".DRAGGED_TASK.",Task 1,')");
})->with([
    'from the end of the same column' => [Status::Todo],
    'from the end of another column' => [Status::Backlog],
]);

test('a card dropped on the header of a scrolled column, or below it, lands beside a card on show', function (Status $from, string $height) {
    $url = boardUrl();

    // In its own column, the card starts in the middle, on show once the column has scrolled.
    if ($from === Status::Todo) {
        addTasks(Status::Todo, ...array_merge(array_slice(manyTitles(), 0, 15), [DRAGGED_TASK], array_slice(manyTitles(), 15)));
    } else {
        addTasks($from, DRAGGED_TASK);
        addTasks(Status::Todo, ...manyTitles());
    }

    $page = visit($url)->resize(1440, 800);
    $page->script(scrollCardsTo(Status::Todo, 800));
    $page->script(noteCardsShownAtDrop(Status::Todo));

    $page->script(dragCard(draggedCard(), Status::Todo, $height));

    $page->assertScript(isDraggedCardInView(Status::Todo));
    $order = $page->script(titlesIn(Status::Todo));
    $titles = explode(',', $order);
    $place = array_search(DRAGGED_TASK, $titles, true);
    $neighbours = array_filter([$titles[$place - 1] ?? null, $titles[$place + 1] ?? null]);
    expect(array_intersect($neighbours, $page->script('window.cardsShownAtDrop')))->not->toBeEmpty();
    $page->refresh();
    $page->assertScript(titlesIn(Status::Todo), $order);
})->with([
    'from the same column' => [Status::Todo],
    'from another column' => [Status::Backlog],
])->with([
    'on the header' => [fn (): string => measure(columnSelector(Status::Todo).' h2', 'top').' + 5'],
    'below the column' => [fn (): string => measure(columnSelector(Status::Todo), 'bottom').' + 12'],
]);

test('a card moved with the keyboard stays in view', function (Status $from, array $keys) {
    $url = boardUrl();
    addTasks($from, DRAGGED_TASK);
    addTasks(Status::Todo, ...manyTitles());
    $page = visit($url)->resize(1440, 800);

    if ($from !== Status::Todo) {
        $page->script(scrollCardsTo(Status::Todo, 1000));
    }

    $page->script('() => '.draggedCard().'.focus()');
    $page->script(pressDragKey('Space'));

    foreach ($keys as $key) {
        $page->script(pressDragKey($key));
        $page->assertScript(isDraggedCardInView(Status::Todo));
    }

    $page->script(pressDragKey('Space'));
    $page->assertScript(isDraggedCardInView(Status::Todo));
    $order = $page->script(titlesIn(Status::Todo));
    expect($order)->not->toStartWith(DRAGGED_TASK);
    $page->refresh();
    $page->assertScript(titlesIn(Status::Todo), $order);
})->with([
    'down its own column' => [Status::Todo, array_fill(0, 14, 'ArrowDown')],
    'down and back up its own column' => [Status::Todo, [...array_fill(0, 14, 'ArrowDown'), ...array_fill(0, 12, 'ArrowUp')]],
    'into a scrolled column and down it' => [Status::Backlog, ['ArrowRight', ...array_fill(0, 12, 'ArrowDown')]],
    'into a scrolled column and up it' => [Status::Backlog, ['ArrowRight', ...array_fill(0, 6, 'ArrowUp')]],
]);

test('a tall card dropped just below a short column\'s last card goes last', function () {
    $url = boardUrl();
    $title = implode(' ', array_fill(0, 20, DRAGGED_TASK));
    addTasks(Status::Backlog, $title);
    addTasks(Status::Todo, 'Mow the lawn', 'Trim the hedge');
    $page = visit($url)->resize(1440, 800);

    $page->script(dragCard(draggedCard(), Status::Todo, measure(cardsSelector(Status::Todo).' > :last-child', 'bottom').' + 20'));

    $page->assertScript(titlesIn(Status::Todo), "Mow the lawn,Trim the hedge,{$title}");
});

test('cancelling a keyboard move shows the card back in its old place', function () {
    $url = boardUrl();
    addTasks(Status::Todo, DRAGGED_TASK, ...manyTitles());
    $page = visit($url)->resize(1440, 800);
    $page->script('() => '.draggedCard().'.focus()');

    foreach (['Space', ...array_fill(0, 14, 'ArrowDown'), 'Escape'] as $key) {
        $page->script(pressDragKey($key));
    }

    $page->assertScript(titlesIn(Status::Todo).".startsWith('".DRAGGED_TASK.",Task 1,')");
    $page->assertScript(isDraggedCardInView(Status::Todo));
});

test('a card held just below a full column goes last once the column has scrolled to its end', function () {
    $url = boardUrl();
    addTasks(Status::Backlog, DRAGGED_TASK);
    addTasks(Status::Todo, ...manyTitles());
    $page = visit($url)->resize(1440, 800);

    $page->script(dragCard(
        draggedCard(),
        Status::Todo,
        measure(columnSelector(Status::Todo), 'bottom').' + 12',
        holdUntil: isScrolledTo('bottom', Status::Todo),
    ));

    $page->assertScript(titlesIn(Status::Todo).".endsWith('Task 30,".DRAGGED_TASK."')");
    $page->assertScript(isDraggedCardInView(Status::Todo));
});
