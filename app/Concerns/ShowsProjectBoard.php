<?php

namespace App\Concerns;

use App\Enums\Status;
use App\Models\Category;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

trait ShowsProjectBoard
{
    use RemembersDoneColumnChoice;

    /**
     * Show the Project's board, with any extra props for the page, and remember it as the user's last-visited Project. A
     * prefetch is not a visit, so it is not remembered; links to a board must not prefetch it, or opening the prefetched page would go
     * unremembered too.
     *
     * @param  array<string, mixed>  $props
     */
    protected function showBoard(Request $request, Project $project, array $props = []): Response
    {
        if (! $request->prefetch()) {
            $request->user()->lastVisitedProject()->associate($project)->save();
        }

        $showAllDone = $this->showsAllDone($request, $project);

        return Inertia::render('projects/show', [
            'project' => $project->only(['id', 'name', 'key']),
            'statuses' => Status::options(),
            'tasks' => fn (): array => $this->boardColumns($project, $showAllDone),
            'showAllDone' => $showAllDone,
            'doneWindowDays' => Task::DONE_WINDOW_DAYS,
            'members' => fn (): array => $this->mentionableMembers($project),
            'categories' => fn (): array => $this->projectCategories($project),
            ...$props,
        ]);
    }

    /**
     * Get the Project's Members by name, for the `@` menu that mentions them in rich text. Only this Project's Members are offered.
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function mentionableMembers(Project $project): array
    {
        return $project->members()
            ->orderBy('name')
            ->get(['users.id', 'users.name'])
            ->map(fn (User $member): array => $member->only(['id', 'name']))
            ->all();
    }

    /**
     * Get the Project's Categories by name, for its settings and the detail dialog's Category picker. Only this Project's Categories
     * are offered.
     *
     * @return array<int, array{id: int, name: string, color: string}>
     */
    private function projectCategories(Project $project): array
    {
        return $project->categories()
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => $this->categoryChip($category))
            ->all();
    }

    /**
     * Get a Category as a chip shows it.
     *
     * @return array{id: int, name: string, color: string}
     */
    private function categoryChip(Category $category): array
    {
        return [
            ...$category->only(['id', 'name']),
            'color' => $category->color->value,
        ];
    }

    /**
     * Get the Project's Tasks as board cards, keyed by Status in board order, with each column in its saved order. Done holds only the
     * Tasks completed within the Done window unless the user has chosen to show all of them.
     *
     * @return array<string, array<int, array{id: int, number: int, identifier: string, title: string, assignees: array<int, array{id: int, name: string}>, categories: array<int, array{id: int, name: string, color: string}>}>>
     */
    private function boardColumns(Project $project, bool $showAllDone): array
    {
        $tasksByStatus = $project->tasks()
            ->with([
                'assignees' => fn (BelongsToMany $query): BelongsToMany => $query->select(['users.id', 'users.name']),
                'categories',
            ])
            ->unless($showAllDone, fn (Builder $query): Builder => $query->shownOnBoard())
            ->orderBy('position')
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (Task $task): string => $task->status->value);

        return collect(Status::cases())
            ->mapWithKeys(fn (Status $status): array => [
                $status->value => $tasksByStatus->get($status->value, collect())
                    ->map(fn (Task $task): array => [
                        ...$task->only(['id', 'number', 'identifier', 'title']),
                        'assignees' => $this->assigneesOf($task),
                        'categories' => $this->categoriesOf($task),
                    ])
                    ->values()
                    ->all(),
            ])
            ->all();
    }

    /**
     * Get the Task's Assignees by name, for its card's avatars and the detail dialog's Assignee picker.
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function assigneesOf(Task $task): array
    {
        return $task->assignees
            ->map(fn (User $assignee): array => $assignee->only(['id', 'name']))
            ->all();
    }

    /**
     * Get the Task's Categories by name, for its card's chips and the detail dialog's Category picker.
     *
     * @return array<int, array{id: int, name: string, color: string}>
     */
    private function categoriesOf(Task $task): array
    {
        return $task->categories
            ->map(fn (Category $category): array => $this->categoryChip($category))
            ->all();
    }
}
