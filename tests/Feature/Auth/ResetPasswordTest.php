<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Run the command as whoever runs the install would, and return the link it prints.
 *
 * @param  array<string, bool>  $options
 */
function printedResetLink(string $email, array $options = []): string
{
    $exitCode = Artisan::call('optigo:reset-password', ['email' => $email, ...$options]);
    expect($exitCode)->toBe(0);

    $link = Str::match('/^\s*(http\S+)\s*$/m', Artisan::output());
    expect($link)->not->toBeEmpty();

    return $link;
}

/**
 * Choose a new password on the page the link opens.
 */
function choosePassword(string $token, string $password): TestResponse
{
    return test()->post(route('password.update'), [
        'token' => $token,
        'email' => 'alex@example.com',
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

test('a locked-out person can open the printed link, choose a new password and sign in without being sent an email', function (string $mailer) {
    Mail::fake();
    Notification::fake();
    config(['mail.default' => $mailer]);
    $user = User::factory()->create(['email' => 'alex@example.com']);

    $link = printedResetLink('alex@example.com');
    $page = $this->get($link)->assertOk()->inertiaProps();
    expect($page['email'])->toBe('alex@example.com');

    choosePassword($page['token'], 'a-brand-new-password')->assertRedirect(route('login'));
    $this->post(route('login.store'), ['email' => 'alex@example.com', 'password' => 'a-brand-new-password']);

    $this->assertAuthenticatedAs($user);
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
})->with(['email off' => 'log', 'email on' => 'smtp']);

test('an unknown email gives a clear message and changes nothing', function () {
    $user = User::factory()->withTwoFactor()->create(['email' => 'alex@example.com']);

    $this->artisan('optigo:reset-password', ['email' => 'alec@example.com', '--disable-two-factor' => true])
        ->expectsOutputToContain('No account uses alec@example.com.')
        ->assertFailed();

    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    $this->assertDatabaseEmpty('password_reset_tokens');
});

test('two-factor authentication is only turned off when asked', function (array $options, bool $staysOn) {
    $user = User::factory()->withTwoFactor()->create(['email' => 'alex@example.com']);

    printedResetLink('alex@example.com', $options);

    expect($user->refresh()->hasEnabledTwoFactorAuthentication())->toBe($staysOn);
})->with([
    'a normal reset' => [[], true],
    'with the option' => [['--disable-two-factor' => true], false],
]);

test('the output says how long the link lasts and what happened to two-factor authentication', function (array $options, string $message) {
    User::factory()->withTwoFactor()->create(['email' => 'alex@example.com']);

    $this->artisan('optigo:reset-password', ['email' => 'alex@example.com', ...$options])
        ->expectsOutputToContain('It works once, for 60 minutes')
        ->expectsOutputToContain($message)
        ->assertSuccessful();
})->with([
    'a normal reset' => [[], 'Two-factor authentication is still on'],
    'with the option' => [['--disable-two-factor' => true], 'Two-factor authentication is now off'],
]);

test('the link works once', function () {
    $user = User::factory()->create(['email' => 'alex@example.com']);
    $token = $this->get(printedResetLink('alex@example.com'))->inertiaProps('token');

    choosePassword($token, 'the-first-password')->assertSessionHasNoErrors();
    choosePassword($token, 'the-second-password')->assertSessionHasErrors('email');

    expect(Hash::check('the-first-password', $user->refresh()->password))->toBeTrue();
});

test('the link stops working after 60 minutes', function (int $minutes, bool $works) {
    $this->freezeSecond();
    $user = User::factory()->create(['email' => 'alex@example.com']);
    $token = $this->get(printedResetLink('alex@example.com'))->inertiaProps('token');

    $this->travel($minutes)->minutes();
    choosePassword($token, 'a-brand-new-password');

    expect(Hash::check('a-brand-new-password', $user->refresh()->password))->toBe($works);
})->with([
    'just before' => [59, true],
    'just after' => [61, false],
]);
