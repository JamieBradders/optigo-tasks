<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Task;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CommentPolicy
{
    /**
     * Determine whether the user can comment on the Task. Any Member of its Project can; non-Members get a 404 so the Task's existence is
     * not revealed.
     */
    public function create(User $user, Task $task): Response
    {
        return $task->project->hasMember($user)
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Determine whether the user can edit the Comment. Only its author can.
     */
    public function update(User $user, Comment $comment): Response
    {
        return $this->allowMembersWho($user, $comment, $comment->isWrittenBy($user), 'Only the author can edit this comment.');
    }

    /**
     * Determine whether the user can permanently delete the Comment. Its author can, and so can the Project's Owner.
     */
    public function delete(User $user, Comment $comment): Response
    {
        return $this->allowMembersWho(
            $user,
            $comment,
            $comment->isWrittenBy($user) || $comment->task->project->isOwnedBy($user),
            'Only the author or the project owner can delete this comment.',
        );
    }

    /**
     * Allow the Members who pass the check, refuse the other Members, and hide the Comment from non-Members with a 404.
     */
    private function allowMembersWho(User $user, Comment $comment, bool $passes, string $message): Response
    {
        if (! $comment->task->project->hasMember($user)) {
            return Response::denyAsNotFound();
        }

        return $passes ? Response::allow() : Response::deny($message);
    }
}
