<?php

use App\Mail\TestMail;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/** A script that lists elements whose text is forced into capitals or set in a monospaced font. */
const OLD_TEXT_STYLES = "Array.from(document.querySelectorAll('body *')).filter((node) => {
    const style = getComputedStyle(node);
    return style.textTransform === 'uppercase' || style.fontFamily.includes('mono');
}).map((node) => node.outerHTML.slice(0, 80)).join()";

/** Open the security settings of someone with two-factor authentication, which first asks for their password. */
function visitSecurity(string ...$recoveryCodes): mixed
{
    test()->actingAs(User::factory()->withTwoFactor()->create([
        'two_factor_recovery_codes' => encrypt(json_encode($recoveryCodes)),
    ]));

    $page = waitForReact(visit(route('security.edit')), '#password');
    $page->fill('#password', 'password');
    $page->click('[data-test="confirm-password-button"]');
    $page->assertPathIsNot('/user/confirm-password');

    return waitForReact($page->navigate(route('security.edit')), '#current_password');
}

test('pages for people who are signed out show the OptiGo Tasks logo', function (Closure $urlOf) {
    $page = visit($urlOf());

    $page->assertScript("document.querySelector('h1').closest('div:has(a)').querySelector('a').innerText.replace(/\\s+/g, ' ').trim()", 'OptiGo Tasks OptiGo. Tasks');
    $page->assertScript('document.querySelectorAll(\'svg[viewBox="0 0 40 42"]\').length', 0);
    $page->assertScript(OLD_TEXT_STYLES, '');
    $page->assertNoJavaScriptErrors();
})->with([
    'log in' => [function (): string {
        User::factory()->create();

        return route('login');
    }],
    'register' => [fn (): string => route('register')],
    'forgot password' => [fn (): string => route('password.request')],
    'reset password' => [fn (): string => route('password.reset', ['token' => 'token', 'email' => 'sam@example.com'])],
    'invitation' => [fn (): string => route('invitations.show', Invitation::factory()->create()->token)],
]);

test('an expired invitation links to the app by its name', function () {
    $page = visit(Invitation::factory()->expired()->create()->url());

    $page->assertSeeLink('Go to OptiGo Tasks');
});

test('the browser\'s icon is the OptiGo Tasks mark', function () {
    expect(file_get_contents(public_path('favicon.svg')))->toContain('<title>OptiGo Tasks</title>')
        ->and(getimagesize(public_path('apple-touch-icon.png')))->toMatchArray([180, 180]);
});

test('a key is typed and shown in capitals without a forced style', function () {
    test()->actingAs(User::factory()->create());
    $page = waitForReact(visit(route('projects.create')), '#key');

    $page->fill('#name', 'Marketing site');
    $page->assertValue('#key', 'MS');
    $page->fill('#key', 'site');

    $page->assertValue('#key', 'SITE');
    $page->assertSee('Tasks will look like SITE-1.');
    $page->assertScript(OLD_TEXT_STYLES, '');

    $page->press('Create project');
    $page->assertPathIs('/projects/SITE');
    expect(Project::query()->sole()->key)->toBe('SITE');
});

test('recovery codes line up, and copy as one code per line', function () {
    $page = visitSecurity('WWWWWWWWWW-iiiiiiiiii', 'iiiiiiiiii-WWWWWWWWWW');
    $page->press('View recovery codes');
    $page->assertSee('WWWWWWWWWW-iiiiiiiiii');

    $page->assertScript(OLD_TEXT_STYLES, '');
    $page->assertScript("new Set(Array.from(document.querySelectorAll('[role=\"listitem\"]')).map((code) => code.getBoundingClientRect().left)).size", 1);
    $page->assertScript("(() => {
        getSelection().selectAllChildren(document.querySelector('[role=\"list\"][aria-label=\"Recovery codes\"]'));
        return getSelection().toString().trim().split(/\\n+/).join('|');
    })()", 'WWWWWWWWWW-iiiiiiiiii|iiiiiiiiii-WWWWWWWWWW');
});

/** A selector for the tabs of the account settings. */
const ACCOUNT_TABS = 'nav[aria-label="Account settings"]';

/** A selector for the button that starts deleting an account. */
const DELETE_ACCOUNT = 'main button:has-text("Delete account")';

test('account settings have the same title and tabs as project settings', function () {
    $page = visitSettings(settingsUrl())->resize(1440, 900);
    $look = fn (string $tabs): string => "(() => {
        const tabs = document.querySelector('{$tabs}');
        const box = (node) => { const { left, top, width, height } = node.getBoundingClientRect(); return [left, top, width, height]; };
        const style = (node) => { const { color, fontSize, fontWeight, borderBottomColor } = getComputedStyle(node); return [color, fontSize, fontWeight, borderBottomColor]; };
        const [current, other] = [tabs.querySelector('[aria-current=\"page\"]'), tabs.querySelector('a:not([aria-current])')];
        return JSON.stringify([box(tabs), style(document.querySelector('h1')), style(current), style(other), current.getBoundingClientRect().height]);
    })()";
    $projectLook = $page->script($look('nav[aria-label="Project settings"]'));

    $page = waitForReact($page->navigate(route('profile.edit')), ACCOUNT_TABS);

    $page->assertScript($look(ACCOUNT_TABS), $projectLook);
    $page->assertScript("Array.from(document.querySelectorAll('h1')).map((heading) => heading.innerText).join()", 'Account settings');
    $page->assertScript("Array.from(document.querySelectorAll('".ACCOUNT_TABS." a')).map((tab) => tab.innerText).join()", 'Profile,Security,Appearance,About');
    $page->assertNoJavaScriptErrors();
});

test('each account tab opens at its own address', function () {
    test()->actingAs(User::factory()->create());
    $page = waitForReact(visit(route('profile.edit')), ACCOUNT_TABS);
    $current = element(ACCOUNT_TABS.' a[aria-current="page"]').'.innerText';
    $page->assertScript($current, 'Profile');

    $page->click(ACCOUNT_TABS.' a[href$="/settings/appearance"]');

    $page->assertPathIs('/settings/appearance');
    $page->assertScript($current, 'Appearance');

    $page->click(ACCOUNT_TABS.' a[href$="/settings/about"]');

    $page->assertPathIs('/settings/about');
    $page->assertScript($current, 'About');

    $page->click(ACCOUNT_TABS.' a[href$="/settings/security"]');

    $page->assertPathIs('/user/confirm-password');
});

test('the about page shows the version above links to the issues and the repository', function () {
    config(['app.version' => '1.2.3']);
    test()->actingAs(User::factory()->create());

    $page = waitForReact(visit('/settings/about'), ACCOUNT_TABS);

    $page->assertSeeIn('[data-test="version"]', '1.2.3');
    $page->assertScript("Array.from(document.querySelectorAll('main a[target=\"_blank\"]')).map((link) => link.href).join()", 'https://github.com/JamieBradders/optigo-tasks/issues,https://github.com/JamieBradders/optigo-tasks');
    $page->assertScript("Boolean(document.querySelector('[data-test=\"version\"]').compareDocumentPosition(document.querySelector('main a[href\$=\"/issues\"]')) & Node.DOCUMENT_POSITION_FOLLOWING)");
    $page->assertNoJavaScriptErrors();
});

test('a profile change can be cancelled or saved, and the buttons appear only then', function () {
    $user = User::factory()->create(['name' => 'Jo Bloggs']);
    test()->actingAs($user);
    $page = waitForReact(visit(route('profile.edit')), '#name');
    $page->assertDontSee('Save changes')->assertDontSee('Cancel');

    $page->fill('#name', 'Sam Taylor');
    $page->press('Cancel');

    $page->assertValue('#name', 'Jo Bloggs')->assertDontSee('Save changes');

    $page->fill('#name', 'Sam Taylor');
    $page->press('Save changes');

    $page->assertSee('Profile updated.')->assertDontSee('Save changes');
    expect($user->refresh()->name)->toBe('Sam Taylor');
});

test('a test email can be sent from the profile', function () {
    Mail::fake();
    test()->actingAs(User::factory()->create(['email' => 'grace@example.com']));
    $page = waitForReact(visit(route('profile.edit')), '#name');

    $page->press('Send test email');

    $page->assertSee('Test email sent to grace@example.com.');
    Mail::assertSent(TestMail::class);
});

test('with email off, nothing offers to send one', function () {
    config(['mail.default' => 'log']);
    $user = User::factory()->create();

    $page = visit(route('login'));
    $page->assertSee('Remember me')->assertDontSee('Forgot your password?');
    $page->navigate(route('password.request'))->assertSee('Ask the person who set up OptiGo Tasks')->assertDontSee('Email password reset link');

    test()->actingAs($user);
    $page = waitForReact(visit(route('profile.edit')), '#name');
    $page->assertSee('To invite someone:')->assertSee('To turn email on:')->assertDontSee('Send test email');
    $page->assertNoJavaScriptErrors();
});

test('an email address that is taken is explained beside the field', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    test()->actingAs(User::factory()->create());
    $page = waitForReact(visit(route('profile.edit')), '#email');

    $page->fill('#email', 'taken@example.com');
    $page->press('Save changes');

    $page->assertAttribute('#email', 'aria-invalid', 'true');
    $page->assertSeeIn('#email-error', 'taken');
});

test('a password can be changed, and the buttons appear only once one is typed', function () {
    $page = visitSecurity('code');
    $page->assertScript("Array.from(document.querySelectorAll('main h2')).map((heading) => heading.innerText).join()", 'Password,Two-factor authentication,Passkeys');
    $page->assertDontSee('Save changes');

    $page->fill('#current_password', 'wrong');
    $page->fill('#password', 'a-New-passw0rd!');
    $page->fill('#password_confirmation', 'a-New-passw0rd!');
    $page->press('Save changes');
    $page->assertAttribute('#current_password', 'aria-invalid', 'true');

    $page->fill('#current_password', 'password');
    $page->fill('#password', 'a-New-passw0rd!');
    $page->fill('#password_confirmation', 'a-New-passw0rd!');
    $page->press('Save changes');

    $page->assertSee('Password updated.')->assertDontSee('Save changes');
    expect(Hash::check('a-New-passw0rd!', User::query()->sole()->password))->toBeTrue();
});

test('deleting an account is a plain last row that asks for the password', function () {
    $user = User::factory()->create();
    test()->actingAs($user);
    $page = waitForReact(visit(route('profile.edit')), '#name');
    $page->assertDontSee('Warning');

    $page->click(DELETE_ACCOUNT);
    $page->assertSeeIn(DIALOG, 'Delete your account?');
    $page->assertScript('document.activeElement.innerText', 'Cancel');
    $page->press('Cancel');
    $page->assertScript('document.activeElement.innerText', 'Delete account');

    $page->click(DELETE_ACCOUNT);
    $page->fill('#delete-password', 'wrong');
    $page->click(DIALOG.' button[type="submit"]');
    $page->assertAttribute('#delete-password', 'aria-invalid', 'true');
    $page->assertScript('document.activeElement.id', 'delete-password');
    expect($user->fresh())->not->toBeNull();

    $page->fill('#delete-password', 'password');
    $page->click(DIALOG.' button[type="submit"]');
    $page->assertPathIs('/register');
    expect($user->fresh())->toBeNull();
});

test('an owner of a shared project is told why their account can\'t be deleted', function () {
    boardUrl('Garden shed');
    $owner = auth()->user();
    actingAsMember();
    test()->actingAs($owner);
    $page = waitForReact(visit(route('profile.edit')), '#name');

    $page->click(DELETE_ACCOUNT);
    $page->fill('#delete-password', 'password');
    $page->click(DIALOG.' button[type="submit"]');

    $page->assertSeeIn(DIALOG, 'You own projects that have other members: Garden shed.');
    expect($owner->fresh())->not->toBeNull();
});

test('the light and dark mode switch stands out in either', function (string $scheme) {
    test()->actingAs(User::factory()->create());
    $page = waitForReact(visit(route('appearance.edit')), 'main button[aria-pressed]');
    $page->press(ucfirst($scheme));
    $page->wait(0.4);

    $chosen = 'main button[aria-pressed="true"]';
    $other = 'main button[aria-pressed="false"]';
    $page->assertScript(element($chosen).'.innerText.trim()', ucfirst($scheme));
    $page->assertScript(styleOf($chosen, 'backgroundColor').' !== '.styleOf($other, 'backgroundColor'));
    $page->assertScript(contrastBetween(styleOf($chosen, 'color'), styleOf('main div:has(> button[aria-pressed])', 'backgroundColor')).' >= 4.5');
    $page->assertScript(contrastBetween(styleOf($other, 'color'), styleOf('main div:has(> button[aria-pressed])', 'backgroundColor')).' >= 4.5');
})->with(['light', 'dark']);

test('fields without a placeholder have a border that stands out', function (string $scheme) {
    User::factory()->withTwoFactor()->create(['email' => 'sam@example.com']);
    $page = waitForReact(visit(route('login')), '#email');
    useScheme($page, $scheme);
    $page->assertScript(contrastBetween(styleOf('#remember', 'borderTopColor'), styleOf('body', 'backgroundColor')).' >= 3');

    $page->fill('#email', 'sam@example.com');
    $page->fill('#password', 'password');
    $page->click('[data-test="login-button"]');
    $page->assertSee('Authentication code');

    $page->assertScript(contrastBetween(styleOf('[data-input-otp-container] div > div', 'borderTopColor'), styleOf('body', 'backgroundColor')).' >= 3');
})->with(['light', 'dark']);

test('a field with an error has a border that stands out in the dark', function () {
    $page = visitSettings(settingsUrl());
    useScheme($page, 'dark');
    $page->fill('#key', 'A');
    $page->press('Save changes');
    $page->assertAttribute('#key', 'aria-invalid', 'true');
    $page->script('() => document.activeElement.blur()');
    $page->wait(0.4);

    $page->assertScript(contrastBetween(styleOf('#key', 'borderColor'), styleOf('body', 'backgroundColor')).' >= 3');
    $page->assertScript(styleOf('#key', 'borderColor').' !== '.styleOf('#name', 'borderColor'));
});

test('account pages fit a phone', function (string $route) {
    if (! in_array($route, ['login', 'register'])) {
        test()->actingAs(User::factory()->create());
    }

    visitOnPhone(route($route))->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
})->with(['login', 'register', 'profile.edit', 'appearance.edit', 'about.show', 'projects.create']);

test('the security settings fit a phone', function () {
    visitSecurity('code')->resize(390, 844)->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});
