<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCommentRequest;
use App\Http\Requests\UpdateCommentRequest;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    /**
     * Add a Markdown Comment to the Task, with the current user as its author.
     */
    public function store(StoreCommentRequest $request, Project $project, Task $task): RedirectResponse
    {
        $task->addComment($request->string('body')->value(), $request->user());

        return to_route('projects.tasks.show', [$project, $task]);
    }

    /**
     * Change the Comment's Markdown body. A Comment whose body changes is marked as edited.
     */
    public function update(UpdateCommentRequest $request, Project $project, Task $task, Comment $comment): RedirectResponse
    {
        $comment->fill($request->validated());

        if ($comment->isDirty('body')) {
            $comment->edited_at = now();
            $comment->save();
        }

        return to_route('projects.tasks.show', [$project, $task]);
    }

    /**
     * Permanently delete the Comment.
     */
    public function destroy(Project $project, Task $task, Comment $comment): RedirectResponse
    {
        Gate::authorize('delete', $comment);

        $comment->delete();

        return to_route('projects.tasks.show', [$project, $task]);
    }
}
