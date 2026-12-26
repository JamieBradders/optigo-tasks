<?php

namespace App\Mail;

use App\Enums\EmailFailure;
use Closure;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use Symfony\Component\Mime\Exception\ExceptionInterface as InvalidEmailException;

/**
 * Sends email on installs where it may be off or set up wrongly, so that nobody is told an email was sent when it was not.
 */
class EmailDelivery
{
    /**
     * Determine whether the install can send email. Without a mail server, emails would only be written to the log.
     */
    public static function isOn(): bool
    {
        return config('mail.default') !== 'log';
    }

    /**
     * Send an email with the given callback, unless email is off. Returns why it was not sent, or null if it was.
     *
     * @param  Closure(): mixed  $send
     */
    public static function attempt(Closure $send): ?EmailFailure
    {
        if (! self::isOn()) {
            return EmailFailure::Off;
        }

        try {
            $send();
        } catch (MailerException|InvalidEmailException $exception) {
            Log::error('An email could not be sent: '.self::withoutCredentials($exception->getMessage()));

            return EmailFailure::fromException($exception);
        }

        return null;
    }

    /**
     * Take the username and password out of an error's message, which can include them. Some providers, such as Postmark, use a secret as
     * the username too. The rest of the error is never logged, as it lists what was sent to the mail server.
     */
    private static function withoutCredentials(string $message): string
    {
        $credentials = array_filter([config('mail.mailers.smtp.username'), config('mail.mailers.smtp.password')]);

        return str_replace($credentials, '[hidden]', $message);
    }
}
