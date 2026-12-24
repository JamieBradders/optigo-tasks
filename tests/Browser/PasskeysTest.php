<?php

use App\Models\User;

/**
 * Visit a page on the given host, on an install set up for that same address. The port is only known once a page is open.
 *
 * The browser treats localhost as secure, like an HTTPS address. It treats 0.0.0.0, which also reaches this computer, as it would
 * any other address over plain HTTP.
 */
function visitWhereAppIsSetUp(string $path, string $host, string $selector): mixed
{
    $page = visit($path)->withHost($host);
    $origin = $page->script('location.origin');
    config(['passkeys.allowed_origins' => [$origin]]);

    return waitForReact($page->navigate($origin.$path), $selector);
}

/** Visit a page on localhost, on an install set up for another address. */
function visitAtAnotherAddress(string $path, string $selector): mixed
{
    config(['passkeys.allowed_origins' => ['https://tasks.example.com']]);

    return waitForReact(visit($path)->withHost('localhost'), $selector);
}

/** Sign in as someone with a passkey who has just confirmed their password. */
function signInWithPasskeyRegistered(): User
{
    $user = User::factory()->create();
    $user->passkeys()->create(['name' => 'Work laptop', 'credential_id' => 'work-laptop', 'credential' => []]);
    test()->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    return $user;
}

test('passkeys are offered at the address the app is set up for', function () {
    User::factory()->create();

    $page = visitWhereAppIsSetUp(route('login', absolute: false), 'localhost', '#email');

    $page->assertSee('Sign in with a passkey')->assertSee('Or continue with email');
});

test('signing in with a password still works where passkeys are not offered', function (Closure $visitLogin) {
    $user = User::factory()->create();

    $page = $visitLogin();

    $page->assertDontSee('passkey')->assertDontSee('Or continue with email');
    $page->fill('#email', $user->email)->fill('#password', 'password')->click('[data-test="login-button"]');
    $page->assertPathIsNot(route('login', absolute: false));
})->with([
    'plain http' => [fn (): mixed => visitWhereAppIsSetUp(route('login', absolute: false), '0.0.0.0', '#email')],
    'a different address' => [fn (): mixed => visitAtAnotherAddress(route('login', absolute: false), '#email')],
]);

test('signing in does not offer a passkey in a browser without support for them', function () {
    User::factory()->create();
    $page = visitWhereAppIsSetUp(route('login', absolute: false), 'localhost', '#email');
    $page->assertSee('Sign in with a passkey');

    $page->script('delete window.PublicKeyCredential');
    $page->click('Forgot your password?')->assertSee('Email password reset link');
    $page->click('log in')->assertSee('Remember me');

    $page->assertDontSee('passkey');
});

test('confirming a password offers a passkey where one can work', function () {
    test()->actingAs(User::factory()->create());

    $page = visitWhereAppIsSetUp(route('password.confirm', absolute: false), 'localhost', '#password');

    $page->assertSee('Confirm with passkey');
});

test('confirming a password does not offer a passkey at another address', function () {
    test()->actingAs(User::factory()->create());

    $page = visitAtAnotherAddress(route('password.confirm', absolute: false), '#password');

    $page->assertDontSee('passkey')
        ->assertDontSee('Or confirm with password');
});

test('a passkey can be added in settings where passkeys work', function () {
    signInWithPasskeyRegistered();

    $page = visitWhereAppIsSetUp(route('security.edit', absolute: false), 'localhost', '#current_password');

    $page->assertSee('Work laptop')->press('Add passkey')->assertSee('Register passkey');
});

test('settings say why passkeys are unavailable, and still list and delete the ones there are', function () {
    $user = signInWithPasskeyRegistered();

    $page = visitAtAnotherAddress(route('security.edit', absolute: false), '#current_password');

    $page->assertSee('Passkeys only work at https://tasks.example.com.')
        ->assertSee('Work laptop')
        ->assertDontSee('Add passkey');
    $page->click('main button:has-text("Remove")');
    $page->click('[role="dialog"] button:has-text("Remove passkey")');
    $page->assertDontSee('Work laptop');
    expect($user->passkeys()->count())->toBe(0);
});

test('settings do not invite someone without passkeys to add one that cannot work', function () {
    test()->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

    $page = visitWhereAppIsSetUp(route('security.edit', absolute: false), '0.0.0.0', '#current_password');

    $page->assertSee('Passkeys need a domain name and HTTPS, but this app is set up for http://0.0.0.0:')
        ->assertDontSee('No passkeys yet')
        ->assertDontSee('Add passkey');
});
