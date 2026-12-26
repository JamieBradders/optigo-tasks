<?php

use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

const INVITE_FIELD = 'main input[type="email"]';

/** The Members tab of a Project with its Owner, Jo Bloggs, and optionally a Member, Sam Taylor, and an Invitation to Alex. */
function membersUrl(bool $withMember = false, bool $withInvitation = false): string
{
    $url = settingsUrl('members');
    $project = Project::query()->where('key', 'LONG')->sole();

    if ($withMember) {
        $project->members()->attach(User::factory()->create(['name' => 'Sam Taylor', 'email' => 'sam@example.com']));
    }

    if ($withInvitation) {
        Invitation::factory()->for($project)->create(['email' => 'alex@example.com']);
    }

    return $url;
}

test('members and invitations share a table, with the owner first and without a menu', function () {
    $page = visitSettings(membersUrl(withMember: true, withInvitation: true));
    $email = User::query()->where('name', 'Jo Bloggs')->sole()->email;

    $page->assertScript(ROWS, "JB Jo Bloggs {$email} Owner|ST Sam Taylor sam@example.com Member|A alex@example.com Invite expires in 7 days Invited");
    $page->assertNotPresent(actionsFor('Jo Bloggs'));
    $page->assertPresent(actionsFor('Sam Taylor'))->assertPresent(actionsFor('alex@example.com'));
    $page->assertSee('Want to leave? Make someone else the owner first.');
    $page->assertNoJavaScriptErrors();
});

test('the invite form opens in place of its button, and cancel puts it back', function () {
    $page = visitSettings(membersUrl());

    $page->assertNotPresent(INVITE_FIELD);
    $page->press('Invite someone');

    $page->assertScript('document.activeElement === '.element(INVITE_FIELD));
    $page->assertDontSee('Invite someone');

    $page->press('Cancel');

    $page->assertNotPresent(INVITE_FIELD);
    $page->assertScript('document.activeElement.innerText.trim()', 'Invite someone');
});

test('sending an invite adds it to the table and closes the form', function () {
    Mail::fake();
    $page = visitSettings(membersUrl());

    $page->press('Invite someone');
    $page->fill(INVITE_FIELD, 'Alex@Example.com');
    $page->press('Send invite');

    $page->assertSeeIn('main > * tbody', 'alex@example.com');
    $page->assertNotPresent(INVITE_FIELD);
    $page->assertPathIs('/projects/LONG/settings/members');
});

test('an invite the server refuses keeps the form open, with the error below the field', function () {
    $page = visitSettings(membersUrl(withMember: true));

    $page->press('Invite someone');
    $page->fill(INVITE_FIELD, 'sam@example.com');
    $page->press('Send invite');

    $page->assertSee('sam@example.com is already a member of this project.');
    $page->assertValue(INVITE_FIELD, 'sam@example.com');
});

test('a member can be removed from their menu, after confirming', function () {
    $page = visitSettings(membersUrl(withMember: true));

    $page->click(actionsFor('Sam Taylor'));
    $page->click(menuItem('Remove'));

    $page->assertSeeIn(DIALOG, 'Remove Sam Taylor from Optigo?');
    $page->assertScript('document.activeElement.innerText', 'Cancel');

    $page->click(DIALOG.' button[type="submit"]');

    $page->assertDontSeeIn('main > * tbody', 'Sam Taylor');
    $page->assertScript('getComputedStyle(document.body).pointerEvents', 'auto');
    $page->assertScript('document.activeElement === '.element(CURRENT_TAB));
});

test('cancelling a confirmation returns focus to the menu\'s button', function () {
    $page = visitSettings(membersUrl(withMember: true));

    $page->click(actionsFor('Sam Taylor'));
    $page->click(menuItem('Remove'));
    $page->click(DIALOG.' button[type="button"]');

    $page->assertNotPresent(DIALOG);
    $page->assertScript('document.activeElement === '.element(actionsFor('Sam Taylor')));
    $page->assertScript('getComputedStyle(document.body).pointerEvents', 'auto');
    $page->assertSeeIn('main > * tbody', 'Sam Taylor');
});

test('making a member the owner takes the controls away from the old one', function () {
    $page = visitSettings(membersUrl(withMember: true));
    $page->press('Invite someone');

    $page->click(actionsFor('Sam Taylor'));
    $page->click(menuItem('Make owner'));
    $page->assertSeeIn(DIALOG, 'Make Sam Taylor the owner of Optigo?');
    $page->click(DIALOG.' button[type="submit"]');

    $page->assertScript(ROWS.'.startsWith("ST Sam Taylor sam@example.com Owner|JB Jo Bloggs")');
    $page->assertDontSee('Invite someone')->assertNotPresent(INVITE_FIELD);
    $page->assertNotPresent('button[aria-label^="Actions for"]');
    $page->assertSee('Leave project');
});

test('an invite can be sent again from its menu', function () {
    Mail::fake();
    $url = membersUrl(withInvitation: true);
    Invitation::query()->sole()->forceFill(['expires_at' => '2020-01-08 12:00:00'])->save();
    $page = visitSettings($url);

    $page->assertSee('Invite expired on 8 Jan 2020');
    $page->click(actionsFor('alex@example.com'));
    $page->assertDontSeeIn(MENU, 'Copy invite link');
    $page->click(menuItem('Resend invite'));

    $page->assertSee('Invite expires in 7 days');
});

test('with email off, a new invite offers its link to copy, and can be renewed later', function () {
    config(['mail.default' => 'log']);
    $page = visitSettings(membersUrl());
    $page->script("() => {
        Object.defineProperty(navigator, 'clipboard', { value: { writeText: async (text) => { window.copied = text; } } });
    }");

    $page->press('Invite someone');
    $page->fill(INVITE_FIELD, 'sam@example.com');
    $page->press('Create invite');

    $page->assertSee("no email was sent because email isn't set up");
    $page->press('Copy invite link');
    $page->assertSee('Invite link copied.');
    $page->assertScript('window.copied.endsWith("/invitations/'.Invitation::query()->sole()->token.'")');

    $page->click(actionsFor('sam@example.com'));
    $page->assertDontSeeIn(MENU, 'Resend invite');
    $page->click(menuItem('Renew invite'));
    $page->assertSee('The invitation for sam@example.com is renewed');
    $page->assertNoJavaScriptErrors();
});

test('an invite can be cancelled from its menu, after confirming', function () {
    $page = visitSettings(membersUrl(withInvitation: true));

    $page->click(actionsFor('alex@example.com'));
    $page->click(menuItem('Cancel invite'));

    $page->assertSeeIn(DIALOG, 'Cancel the invite to alex@example.com?');
    $page->assertScript('document.activeElement.innerText', 'Keep invite');

    $page->click(DIALOG.' button[type="submit"]');

    $page->assertDontSeeIn('main > * tbody', 'alex@example.com');
    expect(Invitation::query()->exists())->toBeFalse();
});

test('an invite\'s link can be copied, over https or not', function (string $isSecure) {
    $page = visitSettings(membersUrl(withInvitation: true));
    $page->script("() => {
        Object.defineProperty(window, 'isSecureContext', { value: {$isSecure} });
        Object.defineProperty(navigator, 'clipboard', { value: { writeText: async (text) => { window.copied = text; } } });
        document.addEventListener('copy', (event) => { window.copied = event.target.value; });
    }");

    $page->click(actionsFor('alex@example.com'));
    $page->click(menuItem('Copy invite link'));

    $page->assertSee('Invite link copied.');
    $page->assertScript('window.copied.endsWith("/invitations/'.Invitation::query()->sole()->token.'")');
})->with(['over https' => 'true', 'over http' => 'false']);

test('other members see the table without controls, and can leave', function () {
    $url = membersUrl(withInvitation: true);
    actingAsMember();
    $page = visitSettings($url);

    $page->assertScript(ROWS.'.includes("alex@example.com Invite expires in 7 days Invited")');
    $page->assertNotPresent('button[aria-label^="Actions for"]');
    $page->assertDontSee('Invite someone')->assertDontSee('Want to leave?');

    $page->click('main button:text-is("Leave project")');
    $page->assertSeeIn(DIALOG, 'Leave Optigo?');
    $page->click(DIALOG.' button[type="submit"]');

    $page->assertPathIsNot('/projects/LONG/settings/members');
    expect(Project::query()->where('key', 'LONG')->sole()->members()->where('name', 'Sam Taylor')->exists())->toBeFalse();
});

test('changing your mind about leaving returns focus to its button', function () {
    $url = membersUrl();
    actingAsMember();
    $page = visitSettings($url);

    $page->click('main button:text-is("Leave project")');
    $page->click(DIALOG.' button[type="button"]');

    $page->assertNotPresent(DIALOG);
    $page->assertScript('document.activeElement.innerText', 'Leave project');
});

test('the members fit a phone, with controls that are easy to tap', function () {
    $url = membersUrl(withMember: true);
    Invitation::factory()->for(Project::query()->where('key', 'LONG')->sole())->create(['email' => str_repeat('long', 12).'@example.com']);
    $page = visitSettings($url, onPhone: true);
    $page->press('Invite someone');

    $page->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    $page->assertScript(measure('main form button[type="button"]', 'top').' === '.measure('main form button[type="submit"]', 'top'));
    $page->assertScript(measure('main table', 'right').' <= window.innerWidth');
    $page->assertScript("Array.from(document.querySelectorAll('main table button, main form input, main form button')).every((control) => control.getBoundingClientRect().height >= 44)");
});
