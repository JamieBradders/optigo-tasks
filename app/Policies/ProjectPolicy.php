<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ProjectPolicy
{
    /**
     * Determine whether the user can view the Project. Non-Members get a 404 so the Project's existence is not revealed.
     */
    public function view(User $user, Project $project): Response
    {
        return $project->hasMember($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can rename the Project or change its Key. Only the Owner can.
     */
    public function update(User $user, Project $project): Response
    {
        return $this->ownerOnly($user, $project, 'Only the project owner can change these settings.');
    }

    /**
     * Determine whether the user can permanently delete the Project. Only the Owner can.
     */
    public function delete(User $user, Project $project): Response
    {
        return $this->ownerOnly($user, $project, 'Only the project owner can delete the project.');
    }

    /**
     * Determine whether the user can manage the Project's Members: invite people, and resend or revoke Invitations. Only the Owner can.
     */
    public function manageMembers(User $user, Project $project): Response
    {
        return $this->ownerOnly($user, $project, 'Only the project owner can manage members.');
    }

    /**
     * Determine whether the user can make another Member the Project's Owner. Only the Owner can.
     */
    public function transferOwnership(User $user, Project $project): Response
    {
        return $this->ownerOnly($user, $project, 'Only the project owner can transfer ownership.');
    }

    /**
     * Determine whether the user can remove the given Member from the Project. Only the Owner can, and not themselves: they must transfer
     * ownership first.
     */
    public function removeMember(User $user, Project $project, User $member): Response
    {
        $response = $this->manageMembers($user, $project);

        if ($response->allowed() && $project->isOwnedBy($member)) {
            return Response::deny(__('The project owner cannot be removed. Transfer ownership to another member first.'));
        }

        return $response;
    }

    /**
     * Determine whether the user can leave the Project. Any Member can except the Owner, who must transfer ownership first.
     */
    public function leave(User $user, Project $project): Response
    {
        if ($project->isOwnedBy($user)) {
            return Response::deny(__('You own this project. Transfer ownership to another member before leaving.'));
        }

        return $this->view($user, $project);
    }

    /**
     * Allow the Owner, refuse other Members, and hide the Project from non-Members.
     */
    private function ownerOnly(User $user, Project $project, string $message): Response
    {
        if ($project->isOwnedBy($user)) {
            return Response::allow();
        }

        return $project->hasMember($user)
            ? Response::deny($message)
            : Response::denyAsNotFound();
    }
}
