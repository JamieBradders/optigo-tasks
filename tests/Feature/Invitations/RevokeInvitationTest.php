<?php

use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;

test('the owner revokes an invitation', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $invitation = Invitation::factory()->for($project)->create();

    $response = $this->actingAs($owner)->delete(route('projects.invitations.destroy', [$project, $invitation]));

    $response->assertRedirect(route('projects.members.index', $project));
    $this->assertModelMissing($invitation);
});

test('other members cannot revoke an invitation', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $invitation = Invitation::factory()->for($project)->create();

    $response = $this->actingAs($member)->delete(route('projects.invitations.destroy', [$project, $invitation]));

    $response->assertForbidden();
    $this->assertModelExists($invitation);
});

test("an invitation cannot be revoked through another project's url", function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $otherInvitation = Invitation::factory()->create();

    $response = $this->actingAs($owner)->delete(route('projects.invitations.destroy', [$project, $otherInvitation]));

    $response->assertNotFound();
    $this->assertModelExists($otherInvitation);
});
