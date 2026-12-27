<?php

namespace App\Http\Controllers;

use App\Concerns\ShowsProjectBoard;
use App\Enums\Status;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class TaskController extends Controller
{
    use ShowsProjectBoard;

    /**
     * Add a Task to the top of its Status column, with the current user as its Creator, and with any Assignees and Categories it was
     * given.
     */
    public function store(StoreTaskRequest $request, Project $project): RedirectResponse
    {
        DB::transaction(function () use ($request, $project): void {
            $task = $project->addTask([
                'title' => $request->safe()->string('title')->value(),
                'description' => $request->validated('description'),
                'status' => $request->safe()->string('status')->value(),
            ], $request->user());

            $task->assignees()->attach($request->validated('assignee_ids', []));
            $task->categories()->attach($request->validated('category_ids', []));
        });

        return to_route('projects.show', $project);
    }

    /**
     * Show the Project's board with the Task open in a dialog over it, and the Task's Comments oldest first.
     */
    public function show(Request $request, Project $project, Task $task): Response
    {
        Gate::authorize('view', $task);

        return $this->showBoard($request, $project, [
            'task' => fn (): array => [
                ...$task->only(['id', 'number', 'identifier', 'title', 'description']),
                'status' => $task->status->value,
                'creator' => $task->creator?->only(['id', 'name']),
                'assignees' => $this->assigneesOf($task),
                'categories' => $this->categoriesOf($task),
                'created_at_diff' => $task->created_at->diffForHumans(),
            ],
            'comments' => function () use ($request, $project, $task): array {
                // Every Comment's permissions check membership of this Project, so its Members are loaded once rather than queried per Comment.
                $project->loadMissing('members');

                return $task->comments()
                    ->with('author')
                    ->oldest()
                    ->oldest('id')
                    ->get()
                    ->map(fn (Comment $comment): array => [
                        ...$comment->only(['id', 'body']),
                        'author' => $comment->author?->only(['id', 'name']),
                        'created_at' => $comment->created_at->toIso8601String(),
                        'created_at_diff' => $comment->created_at->diffForHumans(),
                        'is_edited' => $comment->edited_at !== null,
                        'can' => [
                            'update' => $request->user()->can('update', $comment),
                            'delete' => $request->user()->can('delete', $comment),
                        ],
                    ])
                    ->all();
            },
        ]);
    }

    /**
     * Change the Task's title, Markdown description, Status, Assignees or Categories. A Task given a new Status goes to the top of that
     * column, and given Assignees or Categories replace the ones it had. Either every change is saved or none is.
     */
    public function update(UpdateTaskRequest $request, Project $project, Task $task): RedirectResponse
    {
        DB::transaction(function () use ($request, $project, $task): void {
            $project->lockBoardAndRefresh($task);

            $task->update($request->safe()->only(['title', 'description']));

            if ($request->has('assignee_ids')) {
                $task->assignees()->sync($request->validated('assignee_ids'));
            }

            if ($request->has('category_ids')) {
                $task->categories()->sync($request->validated('category_ids'));
            }

            $status = $request->enum('status', Status::class);

            if ($status !== null && $status !== $task->status) {
                $project->moveTask($task, $status);
            }
        });

        return to_route('projects.tasks.show', [$project, $task]);
    }

    /**
     * Permanently delete the Task and return to the board. Its number is never handed out again.
     */
    public function destroy(Project $project, Task $task): RedirectResponse
    {
        Gate::authorize('delete', $task);

        $task->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Task deleted.')]);

        return to_route('projects.show', $project);
    }
}
