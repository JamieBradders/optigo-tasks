<?php

const DESCRIPTION = '[aria-labelledby="task-description-heading"]';
const DESCRIPTION_BOX = DESCRIPTION.' [data-slot="editor-box"]';
const DESCRIPTION_EDITOR = DESCRIPTION.' .ProseMirror';

const EVERY_FORMAT = <<<'MARKDOWN'
    # Large heading

    A paragraph that is long enough to wrap on to a second line, with **bold**, *italic*, `code` and a [link](https://example.com) in it, so that the way it wraps is compared too.

    ## Medium heading

    - One
    - Two

    ### Small heading

    1. First
    2. Second

    - [ ] To do
    - [x] Done

    > A quote

    ```
    const answer = 42; // A line of code that is much too long to fit in the dialog without wrapping on to another line
    ```

    ![A shed](/favicon.svg)

    The end.
    MARKDOWN;

/** A script that clicks the description's button with this name. */
function clickInDescription(string $name): string
{
    return "() => { Array.from(document.querySelectorAll('".DESCRIPTION." button')).find((button) => button.innerText.trim() === '{$name}').click(); }";
}

/** A script that lists where each block of the description is, how large it and its text are, and its background. */
function descriptionBlocks(string $container): string
{
    return "JSON.stringify(Array.from(document.querySelectorAll('{$container}')).flatMap((root) => Array.from(root.querySelectorAll('h1, h2, h3, p, li, blockquote, pre, pre code, p code, a, img'))).filter((block) => block.textContent !== '' || block.tagName === 'IMG').map((block) => { const { x, y, width, height } = block.getBoundingClientRect(); const style = getComputedStyle(block); return [block.tagName, ...[x, y, width, height].map(Math.round), style.fontSize, style.lineHeight, style.color, style.backgroundColor].join(' '); }))";
}

test('the description is 15px with more line spacing, and its headings are 19px', function () {
    $page = visit(dialogUrl(dialogTask(['description' => EVERY_FORMAT])));

    $page->assertScript(styleOf(DESCRIPTION.' p', 'fontSize'), '15px');
    $page->assertScript(styleOf(DESCRIPTION.' p', 'lineHeight'), '24.75px');

    foreach (['h1', 'h2', '[data-preset] h3'] as $heading) {
        $page->assertScript(styleOf(DESCRIPTION." {$heading}", 'fontSize'), '19px');
    }
});

test('no part of the description moves or changes size when editing starts', function (int $width) {
    $page = visit(dialogUrl(dialogTask(['description' => EVERY_FORMAT])))->resize($width, 1600);
    $page->assertScript(element(DESCRIPTION.' img').'.complete && document.fonts.status === "loaded"');
    $page->wait(0.5);
    $reading = $page->script(descriptionBlocks(DESCRIPTION.' .rte-static-renderer'));

    $page->script(clickInDescription('Edit'));
    $page->assertScript(element(DESCRIPTION_EDITOR).' !== null');
    $page->wait(0.5);

    expect(json_decode($reading))->toHaveCount(24)
        ->and(json_decode($page->script(descriptionBlocks(DESCRIPTION_EDITOR))))->toBe(json_decode($reading));
})->with(['a wide window' => 1440, 'a narrow window' => 500]);

test('the description is edited in a box with a blue border, with Cancel then Save inside at the bottom right', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    $page->script(clickInDescription('Edit'));

    $page->assertScript(styleOf(DESCRIPTION_BOX, 'borderRadius'), '8px');
    $page->assertScript(styleOf(DESCRIPTION_BOX, 'borderTopColor'), 'rgb(59, 120, 196)');
    $page->assertScript("Array.from(document.querySelectorAll('".DESCRIPTION_BOX." button')).map((button) => button.innerText.trim()).filter((name) => ['Cancel', 'Save'].includes(name)).join()", 'Cancel,Save');
    $page->assertScript('Math.round('.measure(DESCRIPTION_BOX, 'right').' - '.measure(DESCRIPTION_BOX.' [data-slot="button"]:last-child', 'right').')', 14);
    $page->assertScript(measure(DESCRIPTION_BOX, 'bottom').' > '.measure(DESCRIPTION_BOX.' [data-slot="button"]:last-child', 'bottom'));
});

test('an edited description is saved, and a cancelled one is not', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])));

    $page->script(clickInDescription('Edit'));
    $page->type(DESCRIPTION_EDITOR, 'Use the blue paint.');
    $page->script(clickInDescription('Cancel'));
    $page->assertScript(element(DESCRIPTION.' .rte-static-renderer').'.innerText', 'Use the green paint.');

    $page->script(clickInDescription('Edit'));
    $page->type(DESCRIPTION_EDITOR, 'Use the red paint.');
    $page->script(clickInDescription('Save'));
    $page->assertScript(element(DESCRIPTION.' .rte-static-renderer').'?.innerText', 'Use the red paint.');
});

test('an empty description says "Add a description…", and is edited in the same place', function () {
    $page = visit(dialogUrl(dialogTask(['description' => null])));
    $prompt = DESCRIPTION.' button';

    $page->assertScript(element($prompt).'.innerText', 'Add a description…');
    $page->assertScript(styleOf($prompt, 'fontSize'), '15px');
    // The dialog grows as it opens, so where it ends up is only known once it has.
    $page->wait(0.5);
    $top = $page->script('Math.round('.measure($prompt, 'top').' + parseFloat('.styleOf($prompt, 'paddingTop').'))');

    $page->click($prompt);

    $page->assertScript('Math.round('.measure(DESCRIPTION_EDITOR.' p', 'top').')', $top);
});

test('the drag handle sits beside the box, inside the dialog', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])))->resize(1440, 900);
    $handle = DESCRIPTION.' .drag-handle';

    $page->script(clickInDescription('Edit'));
    $page->hover(DESCRIPTION_EDITOR.' p');

    $page->assertScript(styleOf($handle, 'visibility'), 'visible');
    $page->assertScript(styleOf($handle, 'opacity'), '1');
    $page->assertScript(measure($handle, 'right').' <= '.measure(DESCRIPTION_BOX, 'left').' && '.measure($handle, 'left').' >= '.measure(DIALOG, 'left'));

    $page->hover($handle.' button');
    $page->assertScript(styleOf($handle, 'visibility'), 'visible');
    $page->click($handle.' button');
    $page->assertScript(element('.block-editor-slash-menu').' !== null');
});

test('the formatting menu is shown whole over the box', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])))->resize(1440, 900);
    $menu = '.block-editor-bubble-menu';

    $page->script(clickInDescription('Edit'));
    $page->assertScript('document.activeElement === '.element(DESCRIPTION_EDITOR));
    $page->script("() => { getSelection().selectAllChildren(document.querySelector('".DESCRIPTION_EDITOR." p')); }");

    $page->assertScript(element($menu).' !== null');
    $page->wait(0.3);
    $page->assertScript("(() => { const { left, right, top, bottom } = document.querySelector('{$menu}').getBoundingClientRect(); return [[left + 4, top + 4], [right - 4, top + 4], [left + 4, bottom - 4], [right - 4, bottom - 4]].every(([x, y]) => document.elementFromPoint(x, y)?.closest('{$menu}')); })()");
});

test('the "/" and "@" menus are not cut off by the box, and can be clicked', function (string $trigger, string $menu, string $item, string $result) {
    $page = visit(dialogUrl(dialogTask(['description' => null])))->resize(1440, 900);

    $page->click(DESCRIPTION.' button');
    $page->assertScript('document.activeElement === '.element(DESCRIPTION_EDITOR));
    $page->keys(DESCRIPTION_EDITOR, $trigger);
    $page->assertScript(element($menu).' !== null');
    $page->wait(0.3);

    $page->assertScript(measure($menu, 'bottom').' > '.measure(DESCRIPTION_BOX, 'bottom').' || '.measure($menu, 'height').' < 100');
    $page->assertScript("(() => { const item = document.querySelector('{$item}'); const { left, top, width, height } = item.getBoundingClientRect(); return item.contains(document.elementFromPoint(left + width / 2, top + height / 2)); })()");

    $page->click($item);
    $page->assertScript(element(DESCRIPTION_EDITOR." {$result}").' !== null');
})->with([
    'commands' => ['/', '.block-editor-slash-menu', '.block-editor-slash-menu button:nth-of-type(2)', 'h1'],
    'mentions' => ['@', '.ext-mention-list', '.ext-mention-list button', '[data-type="mention"]'],
]);

test('on a touch screen, the formatting bar stays within the box', function () {
    $page = visit(dialogUrl(dialogTask(['description' => 'Use the green paint.'])), ['hasTouch' => true, 'isMobile' => true, 'viewport' => ['width' => 700, 'height' => 900]]);
    $bar = DESCRIPTION.' .block-editor-bottom-bar';

    $page->script(clickInDescription('Edit'));

    $page->assertScript(styleOf($bar, 'display').' !== "none"');
    $page->assertScript(measure($bar, 'left').' >= '.measure(DESCRIPTION_BOX, 'left').' && '.measure($bar, 'right').' <= '.measure(DESCRIPTION_BOX, 'right'));
});
