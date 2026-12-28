<?php

use App\Models\Invitation;
use App\Models\Project;
use Illuminate\Support\Facades\Mail;

test('a sign-up over the limit shows a message and keeps what was typed', function () {
    $this->freezeTime();
    $invitation = Invitation::factory()->create();
    foreach (range(1, 10) as $attempt) {
        $this->post(route('invitations.register', $invitation->token));
    }
    $this->flushSession();

    $page = waitForReact(visit($invitation->url()), '#name');
    $page->fill('#name', 'Grace Hopper');
    $page->fill('#password', 'a long password');
    $page->fill('#password_confirmation', 'a long password');
    $page->click('[data-test="register-through-invitation-button"]');

    $page->assertSee('Too many attempts. Please try again in 1 minute.');
    $page->assertValue('#name', 'Grace Hopper');
    $page->assertValue('#password', 'a long password');
    $page->assertValue('#password_confirmation', 'a long password');
    $page->assertNoJavaScriptErrors();
});

test('an invite over the limit shows a message and keeps the form open with the email', function () {
    $this->freezeTime();
    Mail::fake();
    $url = settingsUrl('members');
    $project = Project::query()->where('key', 'LONG')->sole();
    foreach (range(1, 20) as $attempt) {
        $this->post(route('projects.invitations.store', $project));
    }

    $page = visitSettings($url);
    $page->press('Invite someone');
    $page->fill('main input[type="email"]', 'alex@example.com');
    $page->press('Send invite');

    $page->assertSeeIn('#invite-email-error', 'Too many attempts. Please try again in 10 minutes.');
    $page->assertValue('main input[type="email"]', 'alex@example.com');
    $page->assertNoJavaScriptErrors();
});
