<?php

namespace App\Concerns;

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;

trait ShowsProjectBoard
{
    /**
     * Show the Project's board, with any extra props for the page, and remember it as the user's last-visited Project.
     *
     * @param  array<string, mixed>  $props
     */
    protected function showBoard(User $user, Project $project, array $props = []): Response
    {
        $user->lastVisitedProject()->associate($project)->save();

        return Inertia::render('projects/show', [
            'project' => $project->only(['id', 'name', 'key']),
            'statuses' => Status::options(),
            'tasks' => fn (): array => $this->boardColumns($project),
            ...$props,
        ]);
    }

    /**
     * Get the Project's Tasks as board cards, keyed by Status in board order, with each column in its saved order.
     *
     * @return array<string, list<array{id: int, number: int, identifier: string, title: string}>>
     */
    private function boardColumns(Project $project): array
    {
        $tasksByStatus = $project->tasks()
            ->orderBy('position')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (Task $task): string => $task->status->value);

        return collect(Status::cases())
            ->mapWithKeys(fn (Status $status): array => [
                $status->value => $tasksByStatus->get($status->value, collect())
                    ->map(fn (Task $task): array => $task->only(['id', 'number', 'identifier', 'title']))
                    ->values()
                    ->all(),
            ])
            ->all();
    }
}
