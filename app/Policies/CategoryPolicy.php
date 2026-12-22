<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\Project;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CategoryPolicy
{
    /**
     * Determine whether the user can add a Category to the Project. Any Member can; non-Members get a 404 so the Project's existence is
     * not revealed.
     */
    public function create(User $user, Project $project): Response
    {
        return $this->memberOnly($user, $project);
    }

    /**
     * Determine whether the user can rename or recolour the Category. Any Member of its Project can.
     */
    public function update(User $user, Category $category): Response
    {
        return $this->memberOnly($user, $category->project);
    }

    /**
     * Determine whether the user can delete the Category. Any Member of its Project can.
     */
    public function delete(User $user, Category $category): Response
    {
        return $this->memberOnly($user, $category->project);
    }

    /**
     * Allow the Members of the Project, and hide it from everyone else.
     */
    private function memberOnly(User $user, Project $project): Response
    {
        return $project->hasMember($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
