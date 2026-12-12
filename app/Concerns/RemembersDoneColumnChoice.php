<?php

namespace App\Concerns;

use App\Models\Project;
use Illuminate\Http\Request;

trait RemembersDoneColumnChoice
{
    /**
     * Determine whether the user has chosen to see every completed Task in the Project's Done column, not only the recent ones.
     */
    protected function showsAllDone(Request $request, Project $project): bool
    {
        return $request->session()->get($this->showAllDoneKey($project), false);
    }

    /**
     * Remember for the rest of the session whether the user sees every completed Task in the Project's Done column.
     */
    protected function rememberShowAllDone(Request $request, Project $project, bool $showAllDone): void
    {
        $request->session()->put($this->showAllDoneKey($project), $showAllDone);
    }

    /**
     * Get the session key holding the Project's "Show all" choice for its Done column.
     */
    private function showAllDoneKey(Project $project): string
    {
        return "boards.{$project->getKey()}.show_all_done";
    }
}
