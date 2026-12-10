<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class HomeController extends Controller
{
    /**
     * Show guests the welcome page, and send signed-in users to the board they should land on.
     */
    public function __invoke(Request $request): Response|RedirectResponse
    {
        if ($request->user() === null) {
            return Inertia::render('welcome', [
                'canRegister' => User::registrationIsOpen(),
            ]);
        }

        $project = $request->user()->landingProject();

        return $project === null
            ? to_route('projects.create')
            : to_route('projects.show', $project);
    }
}
