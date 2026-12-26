<?php

use App\Mail\TestMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeSmtpServer;

beforeEach(fn () => $this->server = null);

afterEach(function () {
    $this->server?->stop();
});

test('someone can send a test email, which only goes to their own address', function () {
    Mail::fake();
    $user = User::factory()->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($user)->post(route('test-email.store'), ['email' => 'other@example.com']);

    $response->assertRedirect(route('profile.edit'));
    $response->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Test email sent to grace@example.com.']);
    Mail::assertSentCount(1);
    Mail::assertSent(TestMail::class, fn (TestMail $mail): bool => $mail->hasTo('grace@example.com') && ! $mail->hasTo('other@example.com'));
});

test('the test email says that email is working', function () {
    config(['app.name' => 'OptiGo Tasks']);

    (new TestMail)->assertHasSubject('Test email from OptiGo Tasks')->assertSeeInText('Email is working');
});

test('a failed test email explains what is wrong in plain words', function (?string $behaviour, array $settings, string $reason) {
    $this->server = $behaviour === null ? null : FakeSmtpServer::start(
        $behaviour,
        $behaviour === 'starttls' ? FakeSmtpServer::certificate() : null,
    );
    FakeSmtpServer::useForEmail($this->server->port ?? 1, $settings);

    $response = $this->actingAs(User::factory()->create())->post(route('test-email.store'));

    $response->assertRedirect(route('profile.edit'));
    $response->assertInertiaFlash('toast', ['type' => 'error', 'message' => "The test email could not be sent. {$reason}"]);
})->with([
    'email is off' => [null, ['mail.default' => 'log'], "Email isn't set up."],
    'no mail server there' => [null, [], 'The mail server could not be reached. Check its address and port.'],
    'the password is wrong' => ['rejects-password', [], 'The mail server rejected the username or password.'],
    'the password would be sent unencrypted' => ['unencrypted', ['mail.mailers.smtp.host' => '0.0.0.0'], 'The mail server does not offer an encrypted connection, so the password was not sent.'],
    'the certificate is not trusted' => ['starttls', [], 'A secure connection could not be made. Check the port, and that the mail server has a valid certificate.'],
    'encryption is expected on an unencrypted port' => ['unencrypted', ['mail.mailers.smtp.scheme' => 'smtps'], 'A secure connection could not be made. Check the port, and that the mail server has a valid certificate.'],
    'the mail server never answers' => ['silent', [], 'The mail server took too long to answer.'],
    'the sender is not allowed' => ['rejects-sender', [], 'The mail server refused the email. Check that it lets you send from the address you set.'],
    'there is no mail server address' => [null, ['mail.mailers.smtp.host' => null], 'The mail server could not be reached. Check its address and port.'],
    'the from address is not an address' => ['unencrypted', ['mail.from.address' => 'OptiGo'], 'The address to send from, or your own, is not a valid email address.'],
]);

test('test emails are limited to 5 in 10 minutes', function () {
    Mail::fake();
    $this->freezeTime();
    $this->actingAs(User::factory()->create());

    foreach (range(1, 5) as $attempt) {
        $this->post(route('test-email.store'));
    }
    $response = $this->post(route('test-email.store'));

    $response->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'You have sent several test emails already. Try again in 10 minutes.']);
    Mail::assertSentCount(5);

    $this->travel(10)->minutes();
    $this->post(route('test-email.store'));
    Mail::assertSentCount(6);
});

test('guests cannot send a test email', function () {
    Mail::fake();

    $this->post(route('test-email.store'))->assertRedirect(route('login'));

    Mail::assertNothingSent();
});

test('the profile page says whether email is on', function (string $mailer, bool $isOn) {
    config(['mail.default' => $mailer]);

    $response = $this->actingAs(User::factory()->create())->get(route('profile.edit'));

    $response->assertInertia(fn (Assert $page) => $page->where('emailIsOn', $isOn));
})->with(['off' => ['log', false], 'on' => ['array', true]]);
