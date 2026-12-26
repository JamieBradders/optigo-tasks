<?php

use App\Mail\SmtpTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Tests\Support\FakeSmtpServer;

/** This computer, by an address the app does not recognise as such. It stands in for a mail server on another machine. */
const OTHER_MACHINE = '0.0.0.0';

const SAME_MACHINE = '127.0.0.1';

/** The password as it is sent, after the username. */
define('SENT_PASSWORD', base64_encode("sam\0sam\0open-sesame"));

beforeEach(fn () => $this->server = null);

afterEach(function () {
    $this->server?->stop();
});

/** Start a mail server and send an email to it. */
function sendTo(string $behaviour, string $host = OTHER_MACHINE, bool $withPassword = true, bool $trustCertificate = false): void
{
    $certificate = in_array($behaviour, ['encrypted', 'starttls'], true) ? FakeSmtpServer::certificate() : null;
    test()->server = FakeSmtpServer::start($behaviour, $certificate);

    FakeSmtpServer::useForEmail(test()->server->port, [
        'mail.mailers.smtp.host' => $host,
        'mail.mailers.smtp.scheme' => $behaviour === 'encrypted' ? 'smtps' : 'smtp',
        ...($withPassword ? [] : ['mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null]),
    ]);

    $transport = Mail::mailer()->getSymfonyTransport();
    expect($transport)->toBeInstanceOf(SmtpTransport::class);

    if ($trustCertificate) {
        $stream = $transport->getStream();
        assert($stream instanceof SocketStream);
        $stream->setStreamOptions(['ssl' => ['cafile' => $certificate]]);
    }

    Mail::raw('Hello Sam', fn ($message) => $message->to('sam@example.com')->subject('Hi'));
}

test('the password is only sent once the connection is encrypted', function (string $behaviour) {
    sendTo($behaviour, trustCertificate: true);

    expect($this->server->received())
        ->toContain('encrypted: AUTH PLAIN '.SENT_PASSWORD, 'encrypted: Hello Sam')
        ->not->toContain('plain: AUTH');
})->with([
    'encrypted from the start' => 'encrypted',
    'upgraded with STARTTLS' => 'starttls',
]);

test('a password is never sent to another machine unencrypted', function () {
    expect(fn () => sendTo('unencrypted'))->toThrow(TransportException::class, 'TLS required');

    expect($this->server->received())->not->toContain('AUTH')->not->toContain('Hello Sam');
});

test('a password can be sent unencrypted to a mail server on the same machine', function () {
    sendTo('unencrypted', host: SAME_MACHINE);

    expect($this->server->received())->toContain('plain: AUTH PLAIN '.SENT_PASSWORD, 'plain: Hello Sam');
});

test('a mail server that needs no password can be unencrypted', function () {
    sendTo('unencrypted', withPassword: false);

    expect($this->server->received())->toContain('plain: Hello Sam')->not->toContain('AUTH');
});

test('a certificate nobody vouches for is refused', function (string $behaviour) {
    expect(fn () => sendTo($behaviour))->toThrow(TransportException::class, 'certificate verify failed');

    expect($this->server->received())->not->toContain('AUTH')->not->toContain('Hello Sam');
})->with(['encrypted', 'starttls']);

test('sending gives up when its time is over, however the mail server stalls', function (string $behaviour) {
    $startedAt = microtime(true);

    expect(fn () => sendTo($behaviour, host: SAME_MACHINE))->toThrow(TransportException::class, 'timed out');

    expect(microtime(true) - $startedAt)->toBeLessThan(2.0);
})->with([
    'it never answers' => 'silent',
    'each answer is just quick enough' => 'slow',
]);
