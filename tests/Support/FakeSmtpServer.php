<?php

namespace Tests\Support;

use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * A mail server in a process of its own, so that tests can send email over a real connection. See smtp-server.php for its behaviours.
 */
class FakeSmtpServer
{
    private function __construct(private InvokedProcess $process, public readonly int $port, private string $transcript) {}

    public static function start(string $behaviour, ?string $certificate = null): self
    {
        $transcript = (string) tempnam(sys_get_temp_dir(), 'smtp');
        $process = Process::start(array_filter([PHP_BINARY, __DIR__.'/smtp-server.php', $behaviour, $transcript, $certificate]));

        for ($attempt = 0; $attempt < 500; $attempt++) {
            if (preg_match('/^(\d+)\n/', $process->output(), $matches) === 1) {
                return new self($process, (int) $matches[1], $transcript);
            }

            usleep(10_000);
        }

        throw new RuntimeException('The mail server did not start: '.$process->errorOutput());
    }

    /**
     * Set the app up to send email to a mail server on this computer, with a password and little patience.
     *
     * @param  array<string, mixed>  $settings  Settings to use instead.
     */
    public static function useForEmail(int $port, array $settings = []): void
    {
        config([
            'mail.default' => 'smtp',
            'mail.from.address' => 'tasks@example.com',
            'mail.mailers.smtp.host' => '127.0.0.1',
            'mail.mailers.smtp.port' => $port,
            'mail.mailers.smtp.scheme' => 'smtp',
            'mail.mailers.smtp.username' => 'sam',
            'mail.mailers.smtp.password' => 'open-sesame',
            'mail.mailers.smtp.timeout' => 1,
            ...$settings,
        ]);
    }

    /**
     * Get everything the app has sent.
     */
    public function received(): string
    {
        return (string) file_get_contents($this->transcript);
    }

    public function stop(): void
    {
        $this->process->signal(9);
        unlink($this->transcript);
    }

    /**
     * Make a certificate for connecting to this computer, in a file that also holds its key. Nothing trusts it by default.
     */
    public static function certificate(): string
    {
        $path = sys_get_temp_dir().'/optigo-smtp-'.getmypid().'.pem';

        if (! file_exists($path)) {
            Process::run([
                'openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '2', '-subj', '/CN=localhost',
                '-addext', 'subjectAltName=IP:127.0.0.1,IP:0.0.0.0', '-keyout', "{$path}.key", '-out', $path,
            ])->throw();
            file_put_contents($path, file_get_contents("{$path}.key"), FILE_APPEND);
            unlink("{$path}.key");
            register_shutdown_function(fn () => @unlink($path));
        }

        return $path;
    }
}
