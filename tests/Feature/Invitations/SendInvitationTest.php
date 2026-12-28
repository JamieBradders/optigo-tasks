<?php

use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

test('the owner invites someone by email, who is sent the invitation link', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    Mail::fake();
    $this->travelTo('2026-12-20 10:00:00');

    $response = $this->actingAs($owner)->post(route('projects.invitations.store', $project), [
        'email' => ' Grace@Example.com ',
    ]);

    $response->assertRedirect(route('projects.members.index', $project));
    $invitation = Invitation::sole();
    expect($invitation)
        ->project_id->toBe($project->id)
        ->email->toBe('grace@example.com')
        ->expires_at->toDateTimeString()->toBe('2026-12-27 10:00:00');
    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('grace@example.com')
        && $mail->invitation->is($invitation));
});

test('inviting someone who is already a member is refused', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create(['email' => 'grace@example.com']);
    $project = Project::factory()->for($owner, 'owner')->hasAttached($member, [], 'members')->create();
    Mail::fake();

    $response = $this->actingAs($owner)->post(route('projects.invitations.store', $project), [
        'email' => 'GRACE@example.com',
    ]);

    $response->assertInvalid(['email' => 'grace@example.com is already a member of this project.']);
    expect($project->invitations()->exists())->toBeFalse();
    Mail::assertNothingSent();
});

test('inviting an email that already has an invitation is refused', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $invitation = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);
    Mail::fake();

    $response = $this->actingAs($owner)->post(route('projects.invitations.store', $project), [
        'email' => 'grace@example.com',
    ]);

    $response->assertInvalid(['email' => 'grace@example.com has already been invited. Resend the invitation instead.']);
    expect($project->invitations()->pluck('id')->all())->toBe([$invitation->id]);
    Mail::assertNothingSent();
});

test('the same email can be invited to different projects', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    Invitation::factory()->create(['email' => 'grace@example.com']);
    Mail::fake();

    $response = $this->actingAs($owner)->post(route('projects.invitations.store', $project), [
        'email' => 'grace@example.com',
    ]);

    $response->assertValid();
    expect($project->invitations()->pluck('email')->all())->toBe(['grace@example.com']);
    Mail::assertSent(InvitationMail::class);
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();
    Mail::fake();

    $response = $this->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);

    $response->assertRedirect(route('login'));
    expect($project->invitations()->exists())->toBeFalse();
    Mail::assertNothingSent();
});

test('other members cannot invite people', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    Mail::fake();

    $response = $this->actingAs($member)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);

    $response->assertForbidden();
    expect($project->invitations()->exists())->toBeFalse();
    Mail::assertNothingSent();
});

test('non-members get a 404 when inviting people', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    Mail::fake();

    $response = $this->actingAs($user)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);

    $response->assertNotFound();
    expect($project->invitations()->exists())->toBeFalse();
    Mail::assertNothingSent();
});

test('the invitation email shows the OptiGo Tasks logo', function () {
    $mail = new InvitationMail(Invitation::factory()->create());

    $mail->assertSeeInHtml('OptiGo.')->assertDontSeeInHtml('laravel.com');
});

test('sending and resending invitations share a limit of 20 in 10 minutes', function () {
    Mail::fake();
    $this->freezeTime();
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $otherProject = Project::factory()->for($owner, 'owner')->create();
    $invitation = Invitation::factory()->for($otherProject)->create();
    $this->actingAs($owner);

    foreach (range(1, 10) as $number) {
        $this->post(route('projects.invitations.store', $project), ['email' => "guest{$number}@example.com"]);
        $this->post(route('projects.invitations.resend', [$otherProject, $invitation]));
    }
    Mail::assertSentCount(20);
    $membersPage = route('projects.members.index', $project);
    $response = $this->from($membersPage)->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com']);

    $response->assertRedirect($membersPage);
    $response->assertInvalid(['email' => 'Too many attempts. Please try again in 10 minutes.']);
    expect(Invitation::query()->where('email', 'grace@example.com')->exists())->toBeFalse();
    Mail::assertSentCount(20);

    $this->travel(10)->minutes();
    $this->post(route('projects.invitations.store', $project), ['email' => 'grace@example.com'])->assertValid();
    Mail::assertSentCount(21);
});

test("one owner reaching the invitation limit does not affect another's", function () {
    $this->freezeTime();
    Mail::fake();
    $project = Project::factory()->create();
    $otherProject = Project::factory()->create();

    $this->actingAs($project->owner);
    foreach (range(1, 21) as $attempt) {
        $this->post(route('projects.invitations.store', $project));
    }
    $response = $this->actingAs($otherProject->owner)->post(route('projects.invitations.store', $otherProject), ['email' => 'grace@example.com']);

    $response->assertValid();
    Mail::assertSentCount(1);
});
