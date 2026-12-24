<?php

use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

test('resending an invitation emails it again and restarts its 7 days', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $this->travelTo('2026-12-01 09:00:00');
    $invitation = Invitation::factory()->for($project)->create(['email' => 'grace@example.com']);
    $this->travelTo('2026-12-20 10:00:00');
    Mail::fake();

    $response = $this->actingAs($owner)->post(route('projects.invitations.resend', [$project, $invitation]));

    $response->assertRedirect(route('projects.members.index', $project));
    expect($invitation->fresh())
        ->expires_at->toDateTimeString()->toBe('2026-12-27 10:00:00')
        ->token->toBe($invitation->token);
    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('grace@example.com')
        && $mail->invitation->is($invitation));
});

test('other members cannot resend an invitation', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $invitation = Invitation::factory()->for($project)->expired()->create();
    Mail::fake();

    $response = $this->actingAs($member)->post(route('projects.invitations.resend', [$project, $invitation]));

    $response->assertForbidden();
    expect($invitation->fresh()->isExpired())->toBeTrue();
    Mail::assertNothingSent();
});

test("an invitation cannot be resent through another project's url", function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $otherInvitation = Invitation::factory()->expired()->create();
    Mail::fake();

    $response = $this->actingAs($owner)->post(route('projects.invitations.resend', [$project, $otherInvitation]));

    $response->assertNotFound();
    expect($otherInvitation->fresh()->isExpired())->toBeTrue();
    Mail::assertNothingSent();
});
