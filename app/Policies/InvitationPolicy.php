<?php

namespace App\Policies;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class InvitationPolicy
{
    /**
     * Determine whether the user can accept the Invitation: only while it is unexpired, and only with the account it was sent to.
     */
    public function accept(User $user, Invitation $invitation): Response
    {
        if ($invitation->isExpired()) {
            return $this->expired();
        }

        if (! $invitation->isAddressedTo($user)) {
            return Response::deny(__('This invitation was sent to :invited, but you are signed in as :current.', [
                'invited' => $invitation->email,
                'current' => $user->email,
            ]));
        }

        return Response::allow();
    }

    /**
     * Determine whether a visitor can sign up through the Invitation, even while public registration is closed: only while it is unexpired.
     */
    public function register(?User $user, Invitation $invitation): Response
    {
        return $invitation->isExpired() ? $this->expired() : Response::allow();
    }

    /**
     * Refuse an expired Invitation as gone, telling the visitor how to get a fresh one.
     */
    private function expired(): Response
    {
        return Response::denyWithStatus(410, __('This invitation has expired. Ask the project owner to resend it.'));
    }
}
