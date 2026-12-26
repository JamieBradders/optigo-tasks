<?php

namespace App\Http\Controllers;

use App\Concerns\ShowsProjectSettings;
use App\Mail\EmailDelivery;
use App\Models\Invitation;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProjectMemberController extends Controller
{
    use ShowsProjectSettings;

    /**
     * Show the Members tab of the Project's settings. Every Member can see it; only the Owner gets the Invitations' links.
     */
    public function index(Request $request, Project $project): Response
    {
        Gate::authorize('view', $project);

        $canManageMembers = $request->user()->can('manageMembers', $project);

        return $this->showSettingsTab('projects/members', $project, [
            'members' => $project->members()
                ->orderByRaw('users.id = ? desc', [$project->owner_id])
                ->orderBy('name')
                ->orderBy('users.id')
                ->get()
                ->map(fn (User $member): array => [
                    ...$member->only(['id', 'name', 'email']),
                    'is_owner' => $project->isOwnedBy($member),
                ])
                ->all(),
            'invitations' => $project->invitations()
                ->orderBy('email')
                ->get()
                ->map(fn (Invitation $invitation): array => [
                    'id' => $invitation->id,
                    'email' => $invitation->email,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                    'expires_on' => $invitation->expires_at->format('j M Y'),
                    'expires_in_days' => $invitation->daysLeft(),
                    'is_expired' => $invitation->isExpired(),
                    'url' => $canManageMembers ? $invitation->url() : null,
                ])
                ->all(),
            'emailIsOn' => EmailDelivery::isOn(),
            'can' => [
                'manageMembers' => $canManageMembers,
                'leave' => $request->user()->can('leave', $project),
            ],
        ]);
    }

    /**
     * Remove the Member from the Project, unassigning them from its Tasks, and return the Owner to the Members tab.
     */
    public function destroy(Project $project, User $member): RedirectResponse
    {
        Gate::authorize('removeMember', [$project, $member]);

        $project->removeMember($member);

        Inertia::flash('toast', ['type' => 'success', 'message' => __(':name was removed from the project.', ['name' => $member->name])]);

        return to_route('projects.members.index', $project);
    }
}
