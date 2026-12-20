<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterThroughInvitationRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class InvitationAcceptanceController extends Controller
{
    /**
     * Show the invited person what they can do with the Invitation: sign up, sign in, or accept it. They are told when it has expired, or
     * when they are signed in to an account with another email. A guest asked to sign in is brought back here afterwards.
     */
    public function show(Request $request, Invitation $invitation): Response
    {
        $user = $request->user();
        $state = $this->stateFor($invitation, $user);

        if ($state === 'sign-in') {
            $request->session()->put('url.intended', $invitation->url());
        }

        return Inertia::render('invitations/show', [
            'invitation' => [
                'token' => $invitation->token,
                'email' => $invitation->email,
                'project' => $invitation->project->only(['name', 'key']),
                'expires_at' => $invitation->expires_at->toIso8601String(),
            ],
            'state' => $state,
            'refusal' => $user === null ? null : Gate::forUser($user)->inspect('accept', $invitation)->message(),
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Make the signed-in user a Member of the Invitation's Project, and take them to its board.
     */
    public function accept(Request $request, Invitation $invitation): RedirectResponse
    {
        Gate::authorize('accept', $invitation);

        $project = $invitation->accept($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('You joined :project.', ['project' => $project->name])]);

        return to_route('projects.show', $project);
    }

    /**
     * Create an account for the invited email, even while public registration is closed, make it a Member of the Invitation's Project,
     * sign it in and take it to the Project's board.
     */
    public function register(RegisterThroughInvitationRequest $request, Invitation $invitation): RedirectResponse
    {
        $user = DB::transaction(function () use ($request, $invitation): User {
            $user = User::create($request->safe()->only(['name', 'email', 'password']));
            $invitation->accept($user);

            return $user;
        });

        Auth::login($user);
        $request->session()->regenerate();

        $project = $invitation->project;

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Welcome! You joined :project.', ['project' => $project->name])]);

        return to_route('projects.show', $project);
    }

    /**
     * Work out which of the invitation page's states applies to this visitor.
     *
     * @return 'expired'|'register'|'sign-in'|'accept'|'wrong-account'
     */
    private function stateFor(Invitation $invitation, ?User $user): string
    {
        if ($invitation->isExpired()) {
            return 'expired';
        }

        if ($user === null) {
            return User::query()->withEmail($invitation->email)->exists() ? 'sign-in' : 'register';
        }

        return $invitation->isAddressedTo($user) ? 'accept' : 'wrong-account';
    }
}
