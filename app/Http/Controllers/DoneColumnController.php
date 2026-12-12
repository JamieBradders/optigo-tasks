<?php

namespace App\Http\Controllers;

use App\Concerns\RemembersDoneColumnChoice;
use App\Http\Requests\UpdateDoneColumnRequest;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;

class DoneColumnController extends Controller
{
    use RemembersDoneColumnChoice;

    /**
     * Show every completed Task in the board's Done column, or only those inside the Done window. The choice lasts for the session.
     */
    public function update(UpdateDoneColumnRequest $request, Project $project): RedirectResponse
    {
        $this->rememberShowAllDone($request, $project, $request->boolean('show_all'));

        return to_route('projects.show', $project);
    }
}
