<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class TaskPolicy
{
    /**
     * Determine whether the user can add a Task to the Project. Any Member can; non-Members get a 404 so the Project's existence is not revealed.
     */
    public function create(User $user, Project $project): Response
    {
        return $project->hasMember($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can open the Task. Any Member of its Project can; non-Members get a 404 so the Task's existence is not revealed.
     */
    public function view(User $user, Task $task): Response
    {
        return $this->memberOnly($user, $task);
    }

    /**
     * Determine whether the user can change the Task. Any Member of its Project can; non-Members get a 404 so the Task's existence is not revealed.
     */
    public function update(User $user, Task $task): Response
    {
        return $this->memberOnly($user, $task);
    }

    /**
     * Determine whether the user can permanently delete the Task. Any Member of its Project can; non-Members get a 404 so the Task's existence is not revealed.
     */
    public function delete(User $user, Task $task): Response
    {
        return $this->memberOnly($user, $task);
    }

    /**
     * Allow the Members of the Task's Project, and hide the Task from everyone else.
     */
    private function memberOnly(User $user, Task $task): Response
    {
        return $task->project->hasMember($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
