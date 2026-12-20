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
