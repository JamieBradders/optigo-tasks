<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Let someone who is locked out back in on an install that may have no email. The link is printed instead of a new password being set, so
 * that whoever runs the install never learns the password.
 */
#[Signature('optigo:reset-password
    {email : The email address the person signs in with}
    {--disable-two-factor : Also turn off two-factor authentication, for someone who has lost their device}')]
#[Description('Print a one-time link that lets someone choose a new password, without sending an email')]
class ResetPassword extends Command
{
    public function handle(DisableTwoFactorAuthentication $disableTwoFactorAuthentication): int
    {
        $email = $this->argument('email');
        $user = User::query()->withEmail($email)->first();

        if ($user === null) {
            $this->components->error("No account uses {$email}. Nothing has changed.");

            return self::FAILURE;
        }

        if ($this->option('disable-two-factor')) {
            $disableTwoFactorAuthentication($user);
        }

        $broker = config('fortify.passwords');
        $token = Password::broker($broker)->createToken($user);
        $minutes = config("auth.passwords.{$broker}.expire");

        $this->components->info("Send this link to {$user->name}. It works once, for {$minutes} minutes, in a browser that is signed out of the app.");
        $this->line(route('password.reset', ['token' => $token, 'email' => $user->email]));
        $this->newLine();

        if ($this->option('disable-two-factor')) {
            $this->components->info('Two-factor authentication is now off for this account.');
        } elseif ($user->hasEnabledTwoFactorAuthentication()) {
            $this->components->info('Two-factor authentication is still on. If they have lost their device too, run this again with --disable-two-factor.');
        }

        return self::SUCCESS;
    }
}
