<?php

namespace App\Console\Commands;

use App\Mail\EmailDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('app:check-email-settings')]
#[Description('Log a warning if email is off because only some of its settings are filled in')]
class CheckEmailSettings extends Command
{
    public function handle(): int
    {
        $missing = collect([
            'MAIL_HOST' => config('mail.mailers.smtp.host'),
            'MAIL_FROM_ADDRESS' => config('mail.from.address'),
        ])->filter(fn (mixed $value): bool => blank($value))->keys();

        if (! EmailDelivery::isOn() && $missing->count() === 1) {
            Log::warning("Email is off, because {$missing->sole()} is not set.");
        }

        return self::SUCCESS;
    }
}
