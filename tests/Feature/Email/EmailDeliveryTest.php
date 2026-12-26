<?php

use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeSmtpServer;

function turnEmailOff(): void
{
    config(['mail.default' => 'log']);
}

/** Send email to a mail server that behaves in the given way, or to none at all. */
function sendEmailTo(?string $behaviour): void
{
    test()->server = $behaviour === null ? null : FakeSmtpServer::start($behaviour);

    FakeSmtpServer::useForEmail(test()->server->port ?? 1);
}

beforeEach(fn () => $this->server = null);

afterEach(function () {
    $this->server?->stop();
});

test('with email off, inviting someone says so and gives the link to copy', function () {
    turnEmailOff();
    $log = Log::spy();
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();

    $response = $this->actingAs($owner)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);

    $response->assertRedirect(route('projects.members.index', $project));
    $response->assertInertiaFlash('toast', [
        'type' => 'warning',
        'message' => "grace@example.com is invited, but no email was sent because email isn't set up. Send them the link yourself.",
        'inviteLink' => Invitation::sole()->url(),
    ]);
    $log->shouldNotHaveReceived('debug');
});

test('with email off, renewing an invitation restarts its 7 days and gives the link to copy', function () {
    turnEmailOff();
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $invitation = Invitation::factory()->for($project)->expired()->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($owner)->post(route('projects.invitations.resend', [$project, $invitation]));

    $response->assertInertiaFlash('toast', [
        'type' => 'warning',
        'message' => "The invitation for grace@example.com is renewed, but no email was sent because email isn't set up. Send them the link yourself.",
        'inviteLink' => $invitation->url(),
    ]);
    expect($invitation->fresh()->daysLeft())->toBe(7);
});

test('with email off, inviting someone twice is refused with a hint to renew', function () {
    turnEmailOff();
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($owner)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);

    $response->assertInvalid(['email' => 'grace@example.com has already been invited. Renew the invitation instead.']);
});

test('when an invitation cannot be sent, it is kept and the owner gets the link to copy', function () {
    sendEmailTo(null);
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();

    $response = $this->actingAs($owner)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);

    $response->assertRedirect(route('projects.members.index', $project));
    $response->assertInertiaFlash('toast', [
        'type' => 'warning',
        'message' => 'grace@example.com is invited, but the email could not be sent. Send them the link yourself.',
        'inviteLink' => Invitation::sole()->url(),
    ]);
});

test('when a renewed invitation cannot be sent, the owner gets the link to copy', function () {
    sendEmailTo(null);
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $invitation = Invitation::factory()->for($project)->expired()->create(['email' => 'grace@example.com']);

    $response = $this->actingAs($owner)->post(route('projects.invitations.resend', [$project, $invitation]));

    $response->assertInertiaFlash('toast', [
        'type' => 'warning',
        'message' => 'The invitation for grace@example.com is renewed, but the email could not be sent. Send them the link yourself.',
        'inviteLink' => $invitation->url(),
    ]);
    expect($invitation->fresh()->daysLeft())->toBe(7);
});

test('with a working mail server, invitations and password resets reach it', function () {
    sendEmailTo('unencrypted');
    $owner = User::factory()->create(['email' => 'owner@example.com']);
    $project = Project::factory()->for($owner, 'owner')->create();

    $this->actingAs($owner)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com'])
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Invitation sent to grace@example.com.']);
    auth()->logout();
    $this->post(route('password.email'), ['email' => 'owner@example.com'])->assertValid();

    expect($this->server->received())->toContain('RCPT TO:<grace@example.com>', 'RCPT TO:<owner@example.com>');
});

test('the log explains a failed email without the username, which can be a secret too, or the password', function () {
    sendEmailTo('rejects-password');
    config(['mail.mailers.smtp.username' => 'server-token']);
    $path = storage_path('logs/email-test.log');
    config(['logging.default' => 'single', 'logging.channels.single.path' => $path]);
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();

    try {
        $this->actingAs($owner)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);
        $log = file_get_contents($path);
    } finally {
        @unlink($path);
    }

    expect($log)->toContain('authentication failed')
        ->not->toContain('open-sesame')
        ->not->toContain('server-token')
        ->not->toContain(substr(base64_encode('server-token'), 0, 8));
});

test('the members tab says whether invitations are emailed', function (string $mailer, bool $isOn) {
    config(['mail.default' => $mailer]);
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();

    $response = $this->actingAs($owner)->get(route('projects.members.index', $project));

    $response->assertInertia(fn (Assert $page) => $page->where('emailIsOn', $isOn));
})->with(['off' => ['log', false], 'on' => ['array', true]]);

test('with email off, a forgotten password cannot be reset by email', function () {
    turnEmailOff();
    $log = Log::spy();
    $user = User::factory()->create();

    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canResetPassword', false));
    $this->get(route('password.request'))->assertInertia(fn (Assert $page) => $page->where('emailIsOn', false));
    $response = $this->post(route('password.email'), ['email' => $user->email]);

    $response->assertInvalid(['email' => "We can't email you a reset link because email is off. Ask the person who set up OptiGo Tasks to help you get back in."]);
    expect(DB::table('password_reset_tokens')->count())->toBe(0);
    $log->shouldNotHaveReceived('debug');
});

test('with email on, a forgotten password can be reset by email', function () {
    $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('canResetPassword', true));
    $this->get(route('password.request'))->assertInertia(fn (Assert $page) => $page->where('emailIsOn', true));
});

test('when a password reset cannot be sent, the usual message is shown and the failure is logged', function () {
    sendEmailTo(null);
    $log = Log::spy();
    $user = User::factory()->create();

    $response = $this->post(route('password.email'), ['email' => $user->email]);

    $response->assertValid()->assertSessionHas('status', 'We have emailed your password reset link.');
    $log->shouldHaveReceived('error')->once();
});
