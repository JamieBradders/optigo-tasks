<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Mail\EmailDelivery;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(): Response
    {
        return Inertia::render('settings/profile', ['emailIsOn' => EmailDelivery::isOn()]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account, along with the Projects where they are the only Member. This is refused while they own Projects with
     * other Members.
     *
     * The user's Projects are locked first, so nobody can join one between the check and the deletion.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($user): void {
            $ownedProjects = $user->ownedProjects()->lockForUpdate()->get();

            $this->ensureNoOwnedProjectHasOtherMembers($user);

            Auth::logout();

            $ownedProjects->each->delete();
            $user->delete();
        });

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Refuse to continue while the user owns Projects with other Members, naming those Projects.
     *
     * @throws ValidationException
     */
    private function ensureNoOwnedProjectHasOtherMembers(User $user): void
    {
        $projectNames = $user->ownedProjectsWithOtherMembers()->pluck('name');

        if ($projectNames->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages([
            'projects' => __('You own projects that have other members: :projects. Transfer ownership of them before deleting your account.', [
                'projects' => $projectNames->join(', '),
            ]),
        ]);
    }
}
