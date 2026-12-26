<?php

namespace App\Mail;

use Illuminate\Support\Str;
use SensitiveParameter;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Symfony\Component\Mime\RawMessage;

/**
 * Sends email over SMTP without keeping someone waiting for long, and never sends a password over an unencrypted connection to another
 * machine. Laravel's own transport starts its timeout again with every answer from the mail server, and carries on without encryption
 * when the server does not offer it.
 */
class SmtpTransport extends EsmtpTransport
{
    /**
     * How long the mail server may take over one answer. Once an email has taken this long in total, no new step is started either, so
     * sending takes about twice as long at most.
     */
    private readonly float $timeout;

    private float $startedAt = 0;

    /**
     * @param  array{host: string|null, port: int, scheme: string, username: string|null, password: string|null, timeout: float|int, local_domain: string|null, ...}  $config  The mailer's settings in config/mail.php.
     */
    public function __construct(#[SensitiveParameter] array $config)
    {
        $this->timeout = (float) $config['timeout'];

        $stream = new SocketStream;
        $stream->setTimeout($this->timeout);

        parent::__construct((string) $config['host'], (int) $config['port'], $config['scheme'] === 'smtps', stream: $stream);

        $this->setUsername((string) $config['username']);
        $this->setPassword((string) $config['password']);
        $this->setRequireTls(filled($config['username']) && ! $this->isOnThisMachine((string) $config['host']));

        if (filled($config['local_domain'])) {
            $this->setLocalDomain($config['local_domain']);
        }
    }

    public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
    {
        $this->startedAt = microtime(true);

        return parent::send($message, $envelope);
    }

    public function executeCommand(#[SensitiveParameter] string $command, array $codes): string
    {
        if (microtime(true) - $this->startedAt > $this->timeout) {
            throw new TransportException('Sending the email timed out.');
        }

        return parent::executeCommand($command, $codes);
    }

    private function isOnThisMachine(string $host): bool
    {
        return in_array($host, ['localhost', '::1', '[::1]'], true)
            || (Str::startsWith($host, '127.') && filter_var($host, FILTER_VALIDATE_IP) !== false);
    }
}
