<?php

namespace App\Http\Controllers;

use App\Enums\EmailFailure;
use App\Http\Requests\StoreInvitationRequest;
use App\Mail\EmailDelivery;
use App\Mail\InvitationMail;
use App\Models\Invitation;
use App\Models\Project;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;

class InvitationController extends Controller
{
    /**
     * Invite someone to the Project by email. They are sent the link, which the Owner can also copy: straight away if it could not be sent,
     * and always from the Project's settings.
     */
    public function store(StoreInvitationRequest $request, Project $project): RedirectResponse
    {
        $invitation = $project->invitations()->create($request->validated());

        return $this->sendAndReturnToMembers($invitation, fn (?EmailFailure $failure): string => match ($failure) {
            null => __('Invitation sent to :email.', ['email' => $invitation->email]),
            EmailFailure::Off => __(":email is invited, but no email was sent because email isn't set up. Send them the link yourself.", ['email' => $invitation->email]),
            default => __(':email is invited, but the email could not be sent. Send them the link yourself.', ['email' => $invitation->email]),
        });
    }

    /**
     * Email the Invitation again and restart its 7 days.
     */
    public function resend(Project $project, Invitation $invitation): RedirectResponse
    {
        Gate::authorize('manageMembers', $project);

        $invitation->renew();

        return $this->sendAndReturnToMembers($invitation, fn (?EmailFailure $failure): string => match ($failure) {
            null => __('Invitation resent to :email.', ['email' => $invitation->email]),
            EmailFailure::Off => __("The invitation for :email is renewed, but no email was sent because email isn't set up. Send them the link yourself.", ['email' => $invitation->email]),
            default => __('The invitation for :email is renewed, but the email could not be sent. Send them the link yourself.', ['email' => $invitation->email]),
        });
    }

    /**
     * Revoke the Invitation, so its link stops working.
     */
    public function destroy(Project $project, Invitation $invitation): RedirectResponse
    {
        Gate::authorize('manageMembers', $project);

        $invitation->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Invitation to :email cancelled.', ['email' => $invitation->email])]);

        return to_route('projects.members.index', $project);
    }

    /**
     * Email the Invitation's link to the invited address and return the Owner to the Members tab. If it could not be sent, they are
     * offered the link to copy.
     *
     * @param  Closure(EmailFailure|null): string  $describeResult
     */
    private function sendAndReturnToMembers(Invitation $invitation, Closure $describeResult): RedirectResponse
    {
        $failure = EmailDelivery::attempt(fn () => Mail::to($invitation->email)->send(new InvitationMail($invitation)));
        $message = $describeResult($failure);

        Inertia::flash('toast', $failure === null
            ? ['type' => 'success', 'message' => $message]
            : ['type' => 'warning', 'message' => $message, 'inviteLink' => $invitation->url()]);

        return to_route('projects.members.index', $invitation->project);
    }
}
