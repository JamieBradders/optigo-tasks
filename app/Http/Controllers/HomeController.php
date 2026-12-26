<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    /**
     * Send signed-in users to the board they should land on, and guests to log in, or to sign up if nobody has an account yet.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        if ($request->user() === null) {
            return to_route(User::query()->exists() ? 'login' : 'register');
        }

        $project = $request->user()->landingProject();

        return $project === null
            ? to_route('projects.create')
            : to_route('projects.show', $project);
    }
}
