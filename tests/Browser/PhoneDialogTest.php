<?php

use App\Enums\Status;

const COMMENT_EDITOR = '[aria-labelledby="task-comments-heading"] .ProseMirror';

/** Open a Task's dialog, or the new Task dialog, on a phone. */
function openDialogOnPhone(string $dialog, int $width = 390): mixed
{
    $task = dialogTask(['description' => str_repeat("A long paragraph.\n\n", 30)]);

    if ($dialog === 'task') {
        $page = visitOnPhone(dialogUrl($task), $width);
    } else {
        $page = visitOnPhone(route('projects.show', $task->project), $width);
        $page->click(PHONE_NEW_TASK);
    }

    $page->assertScript(element(DIALOG).' !== null');
    // The dialog grows as it opens, so it is only measured once it has.
    $page->wait(0.4);

    return $page;
}

/** A script that makes the browser report the on-screen keyboard as open, leaving this much of the screen above it, scrolled down by some. */
function openKeyboard(int $heightLeft, int $scrolledBy = 0): string
{
    return <<<JS
        async () => {
            Object.defineProperty(window.visualViewport, 'height', { configurable: true, get: () => {$heightLeft} });
            Object.defineProperty(window.visualViewport, 'offsetTop', { configurable: true, get: () => {$scrolledBy} });
            window.visualViewport.dispatchEvent(new Event('resize'));
            await new Promise((resolve) => setTimeout(resolve, 300));
        }
        JS;
}

/** A script that reports the on-screen keyboard as closed again. */
const CLOSE_KEYBOARD = "async () => { delete window.visualViewport.height; delete window.visualViewport.offsetTop; window.visualViewport.dispatchEvent(new Event('resize')); await new Promise((resolve) => setTimeout(resolve, 300)); }";

/** A script that opens a dialog by clicking an element, and reads where the dialog starts and which animation brings it in. */
function openingAnimation(string $selector): string
{
    return <<<JS
        async () => {
            document.querySelector('{$selector}').click();

            while (document.querySelector('[role="dialog"]') === null) {
                await new Promise((resolve) => setTimeout(resolve));
            }

            const dialog = document.querySelector('[role="dialog"]');
            const [animation] = dialog.getAnimations();

            if (animation === undefined) {
                return null;
            }

            animation.pause();
            animation.currentTime = 0;
            const { top } = dialog.getBoundingClientRect();
            const { opacity } = getComputedStyle(dialog);
            animation.finish();

            return { startsBelowScreen: Math.round(top) >= window.innerHeight, opacity };
        }
        JS;
}

test('a dialog fills a phone\'s screen, however little is in it', function (string $dialog, int $width) {
    $page = openDialogOnPhone($dialog, $width);

    $page->assertScript('JSON.stringify((({ left, top, width, height }) => [left, top, width, height].map(Math.round))('.element(DIALOG).'.getBoundingClientRect()))', "[0,0,{$width},844]");
    $page->assertScript(styleOf(DIALOG, 'borderRadius'), '0px');
    $page->assertScript('Math.round('.measure(DIALOG.' dl', 'left').')', 24);
    $page->assertScript('Math.round('.measure(DIALOG_FOOTER, 'bottom').')', 844);
    $page->assertScript(element(DIALOG).'.scrollWidth <= '.element(DIALOG).'.clientWidth');
    $page->assertNoJavaScriptErrors();
})->with(['task', 'new task'])->with([390, 320]);

test('safari colors the space behind the clock to match the dialog, not the dimmed page', function (string $dialog) {
    $page = openDialogOnPhone($dialog);

    // Safari on an iPhone uses the color of the first fixed element it finds at the top of the screen.
    $page->assertScript(styleOf('[data-slot="dialog-overlay"]', 'position'), 'absolute');
    $page->assertScript(styleOf(DIALOG, 'position'), 'fixed');
})->with(['task', 'new task']);

test('a dialog slides up from below the screen', function () {
    $task = dialogTask();
    $page = visitOnPhone(route('projects.show', $task->project));
    $page->assertScript(element(PHONE_NEW_TASK).' !== null');

    expect($page->script(openingAnimation(PHONE_NEW_TASK)))->toBe(['startsBelowScreen' => true, 'opacity' => '1']);
});

test('the description\'s toolbar stays below its text once the dialog has opened', function () {
    $page = openDialogOnPhone('new task');
    $description = '[aria-labelledby="new-task-description-heading"]';

    $page->assertScript(measure("{$description} .block-editor-bottom-bar", 'top').' >= '.measure("{$description} .ProseMirror", 'bottom'));
});

test('every button in a dialog is easy to tap on a phone', function (string $dialog) {
    $page = openDialogOnPhone($dialog);

    $page->assertScript("Array.from(document.querySelectorAll('".DIALOG." button')).filter((button) => button.checkVisibility() && button.getBoundingClientRect().height < 44).map((button) => button.getAttribute('aria-label') ?? button.innerText).join()", '');
})->with(['task', 'new task']);

test('every option in a dialog\'s menus is easy to tap on a phone', function (string $property) {
    $page = openDialogOnPhone('task');
    $options = "Array.from(document.querySelectorAll('[role=\"option\"], [role^=\"menuitem\"], [role=\"menu\"] input'))";

    $page->click($property);

    $page->assertScript("{$options}.length > 0");
    $page->wait(0.3);
    $page->assertScript("{$options}.every((option) => option.getBoundingClientRect().height >= 44)");
})->with(['#task-status', '#task-assignees', '#task-categories']);

test('the new task buttons stay above the on-screen keyboard', function () {
    $page = openDialogOnPhone('new task');

    $page->script(openKeyboard(heightLeft: 450, scrolledBy: 60));

    $page->assertScript(measure(DIALOG, 'top').' >= 60');
    $page->assertScript('Math.round('.measure(DIALOG_FOOTER, 'bottom').')', 510);

    $page->script(CLOSE_KEYBOARD);

    $page->assertScript('Math.round('.measure(DIALOG_FOOTER, 'bottom').')', 844);
});

test('a task gives its room to the text while the on-screen keyboard is open', function () {
    $page = openDialogOnPhone('task');

    $page->script(openKeyboard(heightLeft: 450, scrolledBy: 60));

    $page->assertScript('Math.round('.measure(DIALOG, 'top').')', 60);
    $page->assertScript('Math.round('.measure(DIALOG.' > .overflow-y-auto', 'bottom').')', 510);
    $page->assertScript(element(DIALOG_FOOTER).'.checkVisibility()', false);

    $page->script(CLOSE_KEYBOARD);

    $page->assertScript('Math.round('.measure(DIALOG, 'top').')', 0);
    $page->assertScript('Math.round('.measure(DIALOG_FOOTER, 'bottom').')', 844);
});

test('the browser\'s own bars moving does not hide the footer', function () {
    $page = openDialogOnPhone('task');

    $page->script(openKeyboard(heightLeft: 760));

    $page->assertScript('Math.round('.measure(DIALOG_FOOTER, 'bottom').')', 760);
});

test('the comment box is scrolled clear of the on-screen keyboard', function () {
    $page = openDialogOnPhone('task');

    $page->click(COMMENT_EDITOR);
    $page->script(openKeyboard(heightLeft: 450));

    $page->assertScript(measure(COMMENT_EDITOR, 'bottom').' <= 450');
    $page->assertScript(measure(COMMENT_EDITOR, 'top').' >= '.measure(DIALOG.' [data-slot="dialog-header"]', 'bottom'));
});

test('zooming in does not resize the dialog', function () {
    $page = openDialogOnPhone('task');

    $page->script("() => { Object.defineProperty(window.visualViewport, 'scale', { configurable: true, get: () => 2 }); }");
    $page->script(openKeyboard(heightLeft: 422, scrolledBy: 100));

    $page->assertScript('Math.round('.measure(DIALOG, 'top').')', 0);
    $page->assertScript('Math.round('.measure(DIALOG_FOOTER, 'bottom').')', 844);
});

test('text fields are large enough that an iphone does not zoom in on them', function () {
    $page = openDialogOnPhone('task');

    $page->assertScript(styleOf(COMMENT_EDITOR, 'fontSize'), '16px');

    $page->script("() => { Array.from(document.querySelectorAll('[aria-labelledby=\"task-description-heading\"] button')).find((button) => button.innerText.trim() === 'Edit').click(); }");

    $page->assertScript(styleOf('[aria-labelledby="task-description-heading"] .ProseMirror p', 'fontSize'), '16px');
});

test('rotating the phone keeps the open task and a half-typed comment', function () {
    $page = openDialogOnPhone('task');

    $page->click(COMMENT_EDITOR);
    $page->type(COMMENT_EDITOR, 'Use two coats');
    $page->resize(844, 390);

    $page->assertScript(element(COMMENT_EDITOR).'.innerText', 'Use two coats');
    $page->assertScript('Math.round('.measure(DIALOG, 'width').')', 720);
    $page->assertScript(measure(DIALOG_FOOTER, 'bottom').' <= 390');

    $page->resize(390, 844);

    $page->assertScript(element(COMMENT_EDITOR).'.innerText', 'Use two coats');
});

test('rotating the phone keeps a half-typed new task, and its status', function () {
    $task = dialogTask();
    $page = visitOnPhone(route('projects.show', $task->project));

    $page->click(pillSelector(Status::Done));
    $page->click(PHONE_NEW_TASK);
    $page->fill('#new-task-title', 'Paint the fence');
    $page->resize(844, 390);

    $page->assertValue('#new-task-title', 'Paint the fence');
    $page->assertSeeIn('#new-task-status', 'Done');

    $page->resize(390, 844);

    $page->assertValue('#new-task-title', 'Paint the fence');
});

/**
 * A script that puts the caret at the end of one of the description's paragraphs, counted from 0. The editor opens by taking focus, then
 * scrolling to a caret at the end of its text a frame later, so this waits for both rather than have its own caret replaced.
 */
function placeCaretInParagraph(int $index): string
{
    return <<<JS
        async () => {
            const editor = document.querySelector('[aria-labelledby="task-description-heading"] .ProseMirror');

            while (document.activeElement !== editor) {
                await new Promise((resolve) => setTimeout(resolve));
            }

            await new Promise((resolve) => requestAnimationFrame(resolve));
            getSelection().selectAllChildren(editor.querySelectorAll('p')[{$index}]);
            getSelection().collapseToEnd();
            await new Promise((resolve) => setTimeout(resolve, 100));
        }
        JS;
}

test('the line being typed stays above the formatting toolbar while the on-screen keyboard is open', function () {
    $page = openDialogOnPhone('task');
    $toolbar = '[aria-labelledby="task-description-heading"] .block-editor-bottom-bar';
    $caret = 'getSelection().focusNode.parentElement.getBoundingClientRect().bottom';

    $page->script("() => { Array.from(document.querySelectorAll('[aria-labelledby=\"task-description-heading\"] button')).find((button) => button.innerText.trim() === 'Edit').click(); }");
    $page->assertScript(element($toolbar).' !== null');
    $page->script(placeCaretInParagraph(12));
    $page->script(openKeyboard(heightLeft: 450));

    $page->assertScript('Math.round('.measure($toolbar, 'bottom').')', 450);
    $page->assertScript("{$caret} <= ".measure($toolbar, 'top'));

    // Typing in a paragraph that is behind the toolbar brings it out.
    $page->script(placeCaretInParagraph(14));
    $page->script("() => { const scroller = document.querySelector('[role=\"dialog\"] > .overflow-y-auto'); scroller.scrollTop += {$caret} - 445; }");
    $page->script("() => { document.execCommand('insertText', false, 'x'); }");

    $page->assertScript("{$caret} <= ".measure($toolbar, 'top'));
});

test('the dialog carries on behind the on-screen keyboard, so the board never shows around it', function (string $dialog) {
    $page = openDialogOnPhone($dialog);

    $page->script(openKeyboard(heightLeft: 450, scrolledBy: 60));

    // Anywhere from the end of the contents to the bottom of the screen, across its whole width.
    $page->assertScript("[[2, 512], [195, 600], [388, 700], [195, 842]].every(([x, y]) => document.elementFromPoint(x, y) === document.querySelector('[role=\"dialog\"]'))");
    $page->assertScript("getComputedStyle(document.querySelector('[role=\"dialog\"]'), '::after').backgroundColor === getComputedStyle(document.querySelector('[role=\"dialog\"]')).backgroundColor");
})->with(['task', 'new task']);

test('a dialog closed while the on-screen keyboard is open slides all the way off the screen', function () {
    $page = openDialogOnPhone('task');
    $page->script(openKeyboard(heightLeft: 450));

    $top = $page->script(<<<'JS'
        async () => {
            const dialog = document.querySelector('[role="dialog"]');
            Array.from(dialog.querySelectorAll('button')).find((button) => button.innerText.trim() === 'Close').click();

            while (dialog.dataset.state !== 'closed') {
                await new Promise((resolve) => setTimeout(resolve));
            }

            const [animation] = dialog.getAnimations();
            animation.pause();
            animation.currentTime = animation.effect.getComputedTiming().endTime - 0.01;
            const { top } = dialog.getBoundingClientRect();
            animation.finish();

            return Math.ceil(top) >= innerHeight;
        }
        JS);

    expect($top)->toBeTrue();
});

/** A script that does something, then reads where the dialog's contents end in every frame of the next half a second. */
function dialogEndsAfter(string $action): string
{
    return <<<JS
        async () => {
            const ends = [];
            const start = performance.now();
            {$action};

            while (performance.now() - start < 500) {
                await new Promise((resolve) => requestAnimationFrame(resolve));
                ends.push(Math.round(document.querySelector('[role="dialog"]').getBoundingClientRect().bottom));
            }

            return ends;
        }
        JS;
}

test('the dialog moves down with the on-screen keyboard as it closes, without waiting for it to have closed', function () {
    $page = openDialogOnPhone('task');
    $page->click(COMMENT_EDITOR);
    $page->script(openKeyboard(heightLeft: 450));
    $page->assertScript('Math.round('.measure(DIALOG, 'bottom').')', 450);

    // Safari only reports the new size once the keyboard has gone, so here it is never reported.
    $ends = $page->script(dialogEndsAfter('document.activeElement.blur()'));

    expect(end($ends))->toBe(844)
        ->and($ends)->toBe(collect($ends)->sort()->values()->all())
        ->and(array_filter($ends, fn (int $end): bool => $end > 460 && $end < 834))->not->toBeEmpty();

    $page->assertScript('Math.round('.measure(DIALOG_FOOTER, 'bottom').')', 844);
});

test('the dialog moves up with the on-screen keyboard as it opens', function () {
    $page = openDialogOnPhone('task');
    $page->click(COMMENT_EDITOR);

    $ends = $page->script(dialogEndsAfter("Object.defineProperty(visualViewport, 'height', { configurable: true, get: () => 450 }); visualViewport.dispatchEvent(new Event('resize'))"));

    expect(end($ends))->toBe(450)
        ->and(array_filter($ends, fn (int $end): bool => $end > 460 && $end < 834))->not->toBeEmpty();
});

test('the dialog stays put when moving from one field to another with the on-screen keyboard open', function () {
    $page = openDialogOnPhone('new task');
    $page->script(openKeyboard(heightLeft: 450));

    $ends = $page->script(dialogEndsAfter("document.activeElement.blur(); document.querySelector('[role=\"dialog\"] .ProseMirror').focus()"));

    expect(array_values(array_unique($ends)))->toBe([450]);
});

test('the formatting toolbar moves down with the on-screen keyboard as it closes', function () {
    $page = openDialogOnPhone('task');
    $toolbar = '[aria-labelledby="task-description-heading"] .block-editor-bottom-bar';
    $page->script("() => { Array.from(document.querySelectorAll('[aria-labelledby=\"task-description-heading\"] button')).find((button) => button.innerText.trim() === 'Edit').click(); }");
    $page->assertScript(element($toolbar).' !== null');
    $page->script(placeCaretInParagraph(5));
    $page->script(openKeyboard(heightLeft: 450));

    $page->script('() => { document.activeElement.blur(); }');
    $page->wait(0.1);
    $page->script("() => { document.querySelector('[role=\"dialog\"] > .overflow-y-auto').scrollTop += 1; }");
    $page->wait(0.4);

    $page->assertScript('Math.round('.measure($toolbar, 'bottom').') === Math.round('.measure(DIALOG_FOOTER, 'top').')');
});

test('nothing of the board is left behind an open dialog, and it is back as the dialog closes', function (string $dialog) {
    $page = openDialogOnPhone($dialog);
    $backing = "getComputedStyle(document.querySelector('[data-slot=\"dialog-overlay\"]'), '::after')";

    // Safari on an iPhone moves the page up to show a low field above the keyboard, and draws nothing of a fixed dialog past the end of its
    // own screen. What shows there is the page, so the page itself is covered.
    $page->assertScript("{$backing}.visibility", 'visible');
    $page->assertScript("{$backing}.position", 'absolute');
    $page->assertScript("{$backing}.backgroundColor === getComputedStyle(document.querySelector('[role=\"dialog\"]')).backgroundColor");
    $page->assertScript("parseFloat({$backing}.height) >= document.documentElement.scrollHeight");

    $isCoveredWhileClosing = $page->script(<<<JS
        async () => {
            Array.from(document.querySelectorAll('[role="dialog"] button')).find((button) => button.innerText.trim() === 'Close').click();

            while (document.querySelector('[role="dialog"]').dataset.state !== 'closed') {
                await new Promise((resolve) => setTimeout(resolve));
            }

            return {$backing}.content !== 'none';
        }
        JS);

    expect($isCoveredWhileClosing)->toBeFalse();
})->with(['task', 'new task']);

test('the page is put back when the browser scrolls it to show a low field above the on-screen keyboard', function () {
    $task = dialogTask();
    addTasks(Status::Backlog, ...array_map(fn (int $number): string => "Task {$number}", range(1, 20)));
    $page = visitOnPhone(dialogUrl($task));
    $page->click(COMMENT_EDITOR);

    // Safari goes on reporting where it had scrolled to for a while after the page has been put back.
    $page->script('() => { window.scrollTo(0, 200); }');
    $page->assertScript('window.scrollY', 200);
    $edges = $page->script(<<<'JS'
        async () => {
            Object.defineProperty(visualViewport, 'height', { configurable: true, get: () => 450 });
            Object.defineProperty(visualViewport, 'offsetTop', { configurable: true, get: () => 200 });
            const tops = new Set();
            const bottoms = new Set();
            const start = performance.now();

            while (performance.now() - start < 500) {
                visualViewport.dispatchEvent(new Event('resize'));
                await new Promise((resolve) => requestAnimationFrame(resolve));
                const { top, bottom } = document.querySelector('[role="dialog"]').getBoundingClientRect();
                tops.add(Math.round(top));
                bottoms.add(Math.round(bottom));
            }

            return { tops: [...tops], bottoms: [...bottoms] };
        }
        JS);

    // The room is made at once, or the field would be behind the keyboard until it was.
    expect($edges)->toBe(['tops' => [0], 'bottoms' => [450]]);
    $page->assertScript('window.scrollY', 0);
    $page->assertScript('Math.round('.measure(DIALOG, 'bottom').')', 450);
});
