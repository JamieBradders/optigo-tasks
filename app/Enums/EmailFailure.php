<?php

namespace App\Enums;

use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\UnexpectedResponseException;
use Symfony\Component\Mime\Exception\ExceptionInterface as InvalidEmailException;
use Throwable;

/**
 * Why an email was not sent.
 */
enum EmailFailure
{
    case Off;
    case Unreachable;
    case TimedOut;
    case NotEncrypted;
    case EncryptionFailed;
    case CredentialsRejected;
    case InvalidAddress;
    case Refused;
    case Unknown;

    /**
     * Work out the reason from the error. The mailer gives most of its errors the same type, so this goes by their messages.
     */
    public static function fromException(Throwable $exception): self
    {
        $message = $exception->getMessage();

        return match (true) {
            $exception instanceof InvalidEmailException => self::InvalidAddress,
            Str::contains($message, 'TLS required') => self::NotEncrypted,
            Str::contains($message, 'Failed to authenticate') => self::CredentialsRejected,
            Str::contains($message, 'timed out') => self::TimedOut,
            Str::contains($message, ['STARTTLS', 'SSL operation failed', 'Failed to enable crypto']) => self::EncryptionFailed,
            Str::contains($message, 'Connection could not be established') => self::Unreachable,
            $exception instanceof UnexpectedResponseException => self::Refused,
            default => self::Unknown,
        };
    }

    /**
     * Explain the failure to someone setting email up, without showing any of the settings.
     */
    public function explanation(): string
    {
        return match ($this) {
            self::Off => __("Email isn't set up."),
            self::Unreachable => __('The mail server could not be reached. Check its address and port.'),
            self::TimedOut => __('The mail server took too long to answer.'),
            self::NotEncrypted => __('The mail server does not offer an encrypted connection, so the password was not sent.'),
            self::EncryptionFailed => __('A secure connection could not be made. Check the port, and that the mail server has a valid certificate.'),
            self::CredentialsRejected => __('The mail server rejected the username or password.'),
            self::InvalidAddress => __('The address to send from, or your own, is not a valid email address.'),
            self::Refused => __('The mail server refused the email. Check that it lets you send from the address you set.'),
            self::Unknown => __("Something went wrong. The app's log has the details."),
        };
    }
}
