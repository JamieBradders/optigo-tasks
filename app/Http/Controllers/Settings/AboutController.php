<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class AboutController extends Controller
{
    /**
     * Show what the app is and which version is running.
     */
    public function show(): Response
    {
        $version = config('app.version');

        return Inertia::render('settings/about', [
            'version' => in_array($version, [null, '', 'dev'], true) ? 'Development build' : $version,
        ]);
    }
}
