<?php

use Illuminate\Support\Facades\Log;

test('starting with only half of the email settings logs which one is missing', function (?string $host, ?string $from, string $missing) {
    $log = Log::spy();
    config(['mail.default' => 'log', 'mail.mailers.smtp.host' => $host, 'mail.from.address' => $from]);

    $this->artisan('app:check-email-settings')->assertSuccessful();

    $log->shouldHaveReceived('warning')->once()->with("Email is off, because {$missing} is not set.");
})->with([
    'no from address' => ['smtp.example.com', null, 'MAIL_FROM_ADDRESS'],
    'no host' => [null, 'tasks@example.com', 'MAIL_HOST'],
]);

test('an explicit mailer needs no other settings, so starting logs nothing', function () {
    $log = Log::spy();
    config(['mail.default' => 'array', 'mail.mailers.smtp.host' => null, 'mail.from.address' => 'tasks@example.com']);

    $this->artisan('app:check-email-settings')->assertSuccessful();

    $log->shouldNotHaveReceived('warning');
});

test('starting with all or none of the email settings logs nothing', function (?string $host, ?string $from) {
    $log = Log::spy();
    config(['mail.default' => 'log', 'mail.mailers.smtp.host' => $host, 'mail.from.address' => $from]);

    $this->artisan('app:check-email-settings')->assertSuccessful();

    $log->shouldNotHaveReceived('warning');
})->with([
    'all' => ['smtp.example.com', 'tasks@example.com'],
    'none' => [null, null],
]);
