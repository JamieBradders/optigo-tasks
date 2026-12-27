<?php

namespace App\Models;

use App\Enums\CategoryColor;
use App\Enums\Status;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * @property int $id
 * @property string $name
 * @property string $key
 * @property int $owner_id
 * @property int $last_task_number
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'key'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * Get the Member who owns the Project.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Get the Members of the Project, including its Owner.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Get the Project's pending Invitations.
     *
     * @return HasMany<Invitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class)->chaperone();
    }

    /**
     * Get the Project's Tasks.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class)->chaperone();
    }

    /**
     * Get the Project's Categories.
     *
     * @return HasMany<Category, $this>
     */
    public function categories(): HasMany
    {
        return $this->hasMany(Category::class)->chaperone();
    }

    /**
     * Get the colour a Category created without one is given: the one after the most recently created Category's colour in the
     * palette, so Categories created in a row get different colours. The Project's first Category gets the palette's first colour.
     */
    public function nextCategoryColor(): CategoryColor
    {
        $latestColor = $this->categories()->latest('id')->first()?->color;

        return $latestColor?->next() ?? CategoryColor::cases()[0];
    }

    /**
     * Add a Task to the top of its Status column with the next Task Identifier, recording its Creator.
     *
     * The number is claimed first: claiming it locks the Project's row, so concurrent additions queue up and each sees the column's true top.
     *
     * @param  array{title: string, description?: string|null, status: Status|string}  $attributes
     */
    public function addTask(array $attributes, User $creator): Task
    {
        return DB::transaction(function () use ($attributes, $creator): Task {
            $task = new Task($attributes);
            $task->number = $this->claimNextTaskNumber();
            $task->creator()->associate($creator);

            $topPosition = $this->tasks()->where('status', $task->status)->min('position');
            $task->position = $topPosition === null ? 0 : $topPosition - 1;

            return $this->tasks()->save($task) ?: throw new RuntimeException('The Task could not be saved.');
        });
    }

    /**
     * Move one of the Project's Tasks into a Status column, which may be its current one: directly below the given Task, or to the top
     * of the column when there is none. Placing it against a neighbour rather than an index keeps it where it was dropped even when the
     * board hides some of the column's Tasks.
     *
     * The destination column is renumbered from zero, so its positions stay dense.
     */
    public function moveTask(Task $task, Status $status, ?Task $after = null): void
    {
        DB::transaction(function () use ($task, $status, $after): void {
            $this->lockBoardAndRefresh($task);

            $column = $this->tasks()
                ->where('status', $status)
                ->whereKeyNot($task->getKey())
                ->orderBy('position')
                ->orderByDesc('id')
                ->get()
                ->all();

            array_splice($column, $this->indexBelow($column, $after), 0, [$task]);
            $task->status = $status;

            foreach ($column as $index => $columnTask) {
                $columnTask->position = $index;
                $columnTask->save();
            }
        });
    }

    /**
     * Make other changes to the Project's board wait until the current transaction ends, as addTask() does, then re-read the Task, which
     * may have been changed by whoever held the lock before. Without that, saving the Task would skip any value that only looks unchanged.
     *
     * Call this inside a database transaction, before changing the Task.
     */
    public function lockBoardAndRefresh(Task $task): void
    {
        static::query()->whereKey($this->getKey())->lockForUpdate()->value('id');

        $task->refresh();
    }

    /**
     * Find the index directly below the given Task in a column, or the top of the column when there is no Task, or when it has left the
     * column since the move was requested.
     *
     * @param  array<int, Task>  $column
     */
    private function indexBelow(array $column, ?Task $after): int
    {
        foreach ($column as $index => $columnTask) {
            if ($after !== null && $columnTask->is($after)) {
                return $index + 1;
            }
        }

        return 0;
    }

    /**
     * Claim the next number in the Project's Task sequence. Numbers are never handed out twice, even after a Task is deleted.
     *
     * Call this inside a database transaction, so the claimed number stays locked until the Task using it is saved.
     */
    public function claimNextTaskNumber(): int
    {
        $this->increment('last_task_number');

        $number = (int) static::query()->whereKey($this->getKey())->value('last_task_number');

        $this->forceFill(['last_task_number' => $number])->syncOriginalAttribute('last_task_number');

        return $number;
    }

    /**
     * Determine whether the given user is a Member of the Project. Once the Members have been loaded, they are checked without another
     * query, so a page can ask about many records of one Project cheaply.
     */
    public function hasMember(User $user): bool
    {
        if ($this->relationLoaded('members')) {
            return $this->members->contains($user);
        }

        return $this->members()->whereKey($user->getKey())->exists();
    }

    /**
     * Remove the Member from the Project and unassign them from every one of its Tasks. Their Comments, and the Tasks they created, stay
     * attributed to them.
     */
    public function removeMember(User $member): void
    {
        DB::transaction(function () use ($member): void {
            $this->members()->detach($member);

            $member->assignedTasks()->detach($this->tasks()->pluck('id'));
        });
    }

    /**
     * Get the directory on the private disk that holds the images uploaded to the Project's rich text. It is named after the Project's id,
     * not its Key, so image URLs stored in Markdown keep working when the Key changes.
     */
    public function imagesDirectory(): string
    {
        return "projects/{$this->getKey()}/images";
    }

    /**
     * Determine whether the given user is the Project's Owner.
     */
    public function isOwnedBy(User $user): bool
    {
        return $this->owner_id === $user->getKey();
    }
}
