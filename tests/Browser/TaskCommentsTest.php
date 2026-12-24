<?php

use App\Models\Comment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

const COMMENTS = '[aria-labelledby="task-comments-heading"]';
const COMMENT = COMMENTS.' li';
const NEW_COMMENT = COMMENTS.' > :last-child';
const NEW_COMMENT_BOX = NEW_COMMENT.' [data-slot="editor-box"]';
const NEW_COMMENT_EDITOR = NEW_COMMENT.' .ProseMirror';
const SEND_BUTTON = 'button[aria-label="Send comment"]';
const COUNT_COMMENTS = 'document.querySelectorAll(\''.COMMENT.'\').length';

/** Add a Comment to a Task, written by the signed-in Member unless someone else is given. */
function commentOn(Task $task, string $body, ?User $author = null, array $attributes = []): Comment
{
    return Comment::factory()
        ->for($task)
        ->for($author ?? $task->project->owner, 'author')
        ->create(['body' => $body, ...$attributes]);
}

/** A script that pastes an image into the new Comment, while its upload is held up until `window.finishUpload()` is called. */
function pasteImageSlowly(): string
{
    return "() => {
        const send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.send = function (...args) { window.finishUpload = () => send.apply(this, args); };
        const bytes = Uint8Array.from(atob('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='), (character) => character.charCodeAt(0));
        const clipboardData = new DataTransfer();
        clipboardData.items.add(new File([bytes], 'shed.png', { type: 'image/png' }));
        document.querySelector('".NEW_COMMENT_EDITOR."').dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }));
    }";
}

/** A script that presses the send shortcut in the new Comment. */
function pressSendShortcut(string $modifier): string
{
    return "() => { document.querySelector('".NEW_COMMENT_EDITOR."').dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', {$modifier}: true, bubbles: true, cancelable: true })); }";
}

test('a comment shows its avatar beside its author and time, above its text', function () {
    $task = dialogTask();
    commentOn($task, 'Amber works for me.', User::factory()->create(['name' => 'Ann Lee']));
    $page = visit(dialogUrl($task));

    $page->assertScript(element(COMMENT.' [data-slot="avatar"]').'.offsetWidth', 26);
    $page->assertScript(styleOf(COMMENT.' [data-slot="avatar-fallback"]', 'fontSize'), '10px');
    $page->assertScript(element(COMMENT).".innerText.replace(/\\s+/g, ' ').startsWith('AL Ann Lee ')");
    $page->assertScript(measure(COMMENT.' time', 'bottom').' <= '.measure(COMMENT.' p', 'top'));
    $page->assertScript(styleOf(COMMENT.' p', 'fontSize'), '14px');
    $page->assertScript(styleOf(COMMENT.' p', 'lineHeight'), '21px');
    $page->assertScript(styleOf(COMMENTS, 'borderTopWidth'), '0px');
});

test('a comment keeps its exact time, whether it was edited, and its options', function () {
    $task = dialogTask();
    commentOn($task, 'Amber works for me.', attributes: ['created_at' => now()->subDay(), 'edited_at' => now()]);
    $page = visit(dialogUrl($task));

    $page->assertScript(element(COMMENT).".innerText.includes('edited')");
    $page->hover(COMMENT.' time');
    $page->assertScript(element('[data-slot="tooltip-content"]').".innerText.includes('".now()->subDay()->year."')");
    $page->click(COMMENT.' button[aria-label="Comment options"]');
    $page->assertScript('Array.from(document.querySelectorAll("[role=menuitem]")).map((item) => item.innerText.trim()).join()', 'Edit,Delete');
});

test('comments are oldest first, with the box for a new one at the bottom', function () {
    $task = dialogTask();
    commentOn($task, 'Second', attributes: ['created_at' => now()->subHour()]);
    commentOn($task, 'First', attributes: ['created_at' => now()->subDay()]);
    $page = visit(dialogUrl($task));

    $page->assertScript("Array.from(document.querySelectorAll('".COMMENT." p')).map((text) => text.innerText).join()", 'First,Second');
    $page->assertScript(measure(NEW_COMMENT_BOX, 'top').' > '.measure(COMMENT.':last-child', 'bottom'));
});

test('the new comment box is one line that grows, with a 30px arrow button that stays at the bottom', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->assertScript(element(NEW_COMMENT_BOX).'.offsetHeight', 42);
    $page->assertScript(element(SEND_BUTTON).'.offsetWidth', 30);
    $page->assertScript(element(SEND_BUTTON).'.offsetHeight', 30);
    $page->assertScript('Math.round('.measure(NEW_COMMENT.' [data-slot="avatar"]', 'top').' - '.measure(NEW_COMMENT_BOX, 'top').')', 8);

    $page->click(NEW_COMMENT_EDITOR);
    foreach (['One', 'Two', 'Three'] as $line) {
        $page->keys(NEW_COMMENT_EDITOR, [...str_split($line), 'Enter']);
    }

    $page->assertScript(element(NEW_COMMENT_BOX).'.offsetHeight > 100');
    $page->assertScript('Math.round('.measure(NEW_COMMENT_BOX, 'bottom').' - '.measure(SEND_BUTTON, 'bottom').')', 6);
});

test('the send button is grey until there is something to send', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->assertScript(styleOf(SEND_BUTTON, 'backgroundColor'), 'rgb(117, 116, 111)');
    $page->assertScript(styleOf(SEND_BUTTON, 'opacity'), '1');
    $page->assertScript(element(SEND_BUTTON).'.ariaDisabled', 'true');

    $page->type(NEW_COMMENT_EDITOR, 'Amber works for me.');

    $page->assertScript(styleOf(SEND_BUTTON, 'backgroundColor'), 'rgb(36, 36, 34)');
    $page->assertScript(element(SEND_BUTTON).'.ariaDisabled', 'false');
});

test('the send button has the shortcut in its tooltip, to suit the computer', function (string $userAgent, string $shortcut) {
    $page = visit(dialogUrl(dialogTask()), ['userAgent' => $userAgent]);

    $page->hover(SEND_BUTTON);

    $page->assertScript(element('[data-slot="tooltip-content"] [data-slot="kbd-group"]').".innerText.replace(/\\s+/g, ' ')", $shortcut);
})->with([
    'a Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', '⌘ Enter'],
    'Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64)', 'Ctrl Enter'],
]);

test('a comment is sent with the button or the shortcut, which empties the box', function (string $send) {
    $page = visit(dialogUrl(dialogTask()));

    $page->type(NEW_COMMENT_EDITOR, 'Amber works for me.');
    $page->script($send);

    $page->assertScript(COUNT_COMMENTS, 1);
    $page->assertScript(element(COMMENT.' p').'.innerText', 'Amber works for me.');
    $page->assertScript(element(NEW_COMMENT_EDITOR).'.innerText.trim()', '');
    $page->assertScript(element(NEW_COMMENT_BOX).'.offsetHeight', 42);
})->with([
    'the button' => "() => { document.querySelector('".SEND_BUTTON."').click(); }",
    '⌘ Enter' => fn (): string => pressSendShortcut('metaKey'),
    'Ctrl Enter' => fn (): string => pressSendShortcut('ctrlKey'),
]);

test('an empty comment cannot be sent', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->assertScript(element(SEND_BUTTON).' !== null');
    $page->script("() => { document.querySelector('".SEND_BUTTON."').click(); }");
    $page->script(pressSendShortcut('ctrlKey'));
    $page->wait(0.5);

    $page->assertScript(COUNT_COMMENTS, 0);
    $page->assertScript(element(NEW_COMMENT).'.innerText.includes("required")', false);
});

test('a comment cannot be sent twice', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->type(NEW_COMMENT_EDITOR, 'Amber works for me.');
    $page->script("async () => { const button = document.querySelector('".SEND_BUTTON."'); button.click(); await new Promise((resolve) => setTimeout(resolve)); window.disabledWhileSending = button.ariaDisabled; button.click(); }");
    $page->assertScript(COUNT_COMMENTS, 1);
    $page->wait(0.5);

    $page->assertScript('window.disabledWhileSending', 'true');
    $page->assertScript(COUNT_COMMENTS, 1);
});

test('a comment cannot be sent while an image is uploading', function () {
    Storage::fake();
    $page = visit(dialogUrl(dialogTask()));

    $page->type(NEW_COMMENT_EDITOR, 'Here it is:');
    $page->script(pasteImageSlowly());

    $page->assertScript(element(SEND_BUTTON).'.ariaDisabled', 'true');
    $page->script("() => { document.querySelector('".SEND_BUTTON."').click(); }");
    $page->wait(0.3);
    $page->assertScript(COUNT_COMMENTS, 0);

    $page->script('() => { window.finishUpload(); }');
    $page->assertScript(element(NEW_COMMENT_EDITOR.' img').' !== null');
    $page->assertScript(element(SEND_BUTTON).'.ariaDisabled', 'false');
});

test('a comment is edited in the same style of box, with Cancel then Save', function () {
    $task = dialogTask();
    commentOn($task, 'Amber works for me.');
    $page = visit(dialogUrl($task));
    $box = COMMENT.' [data-slot="editor-box"]';

    $page->hover(COMMENT);
    $page->click(COMMENT.' button[aria-label="Comment options"]');
    $page->click('[role="menuitem"]:first-child');

    $page->assertScript(styleOf($box, 'borderTopColor'), 'rgb(59, 120, 196)');
    $page->assertScript("Array.from(document.querySelectorAll('{$box} button')).map((button) => button.innerText.trim()).join()", 'Cancel,Save');

    $page->type(COMMENT.' .ProseMirror', 'Red works for me.');
    $page->click($box.' button:last-child');

    $page->assertScript(element($box).' === null');
    $page->assertScript(element(COMMENT.' p').'.innerText', 'Red works for me.');
});

test('a comment keeps its formatting and mentions', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->click(NEW_COMMENT_EDITOR);
    $page->keys(NEW_COMMENT_EDITOR, [...str_split('**Amber** @')]);
    $page->click('.ext-mention-list button');
    $page->click(SEND_BUTTON);

    $page->assertScript(element(COMMENT.' p strong').'?.innerText', 'Amber');
    $page->assertScript(element(COMMENT.' [data-type="mention"]').'?.innerText', '@Jo Bloggs');
});

test('a line kept as plain text is not a list when the comment is sent and edited again', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->click(NEW_COMMENT_EDITOR);
    $page->keys(NEW_COMMENT_EDITOR, str_split('2026. '));
    $page->assertScript(element(NEW_COMMENT_EDITOR.' ol').' !== null');
    $page->keys(NEW_COMMENT_EDITOR, ['Backspace', ...str_split('A year')]);
    $page->click(SEND_BUTTON);

    $page->assertScript(element(COMMENT.' .rte-static-renderer p').'?.innerText', '2026. A year');
    $page->assertScript(element(COMMENT.' .rte-static-renderer ol').' === null');

    $page->hover(COMMENT);
    $page->click(COMMENT.' button[aria-label="Comment options"]');
    $page->click('[role="menuitem"]:first-child');

    $page->assertScript(element(COMMENT.' .ProseMirror > p').'?.innerText', '2026. A year');
    $page->assertScript(element(COMMENT.' .ProseMirror ol').' === null');
});

test('a comment of only spaces and empty lines cannot be sent', function () {
    $page = visit(dialogUrl(dialogTask()));

    $page->click(NEW_COMMENT_EDITOR);
    $page->keys(NEW_COMMENT_EDITOR, ['Space', 'Space', 'Shift+Enter', 'Enter', 'Space']);

    $page->assertScript(element(NEW_COMMENT_BOX).'.offsetHeight > 42');
    $page->assertScript(element(SEND_BUTTON).'.ariaDisabled', 'true');
});
