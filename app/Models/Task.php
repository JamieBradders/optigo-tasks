<?php

namespace App\Models;

use App\Enums\Status;
use Carbon\CarbonImmutable;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $project_id
 * @property int $number
 * @property string $title
 * @property string|null $description Markdown, as ADR 0002 sets out.
 * @property Status $status
 * @property int $position
 * @property int|null $creator_id
 * @property CarbonImmutable|null $completed_at
 * @property-read string $identifier
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['title', 'description', 'status'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    /**
     * How many days a completed Task stays in the board's Done column before it is hidden behind "Show all".
     */
    public const int DONE_WINDOW_DAYS = 14;

    /**
     * Record when the Task entered Done, however it got there, and clear it when the Task leaves Done.
     */
    protected static function booted(): void
    {
        static::saving(function (Task $task): void {
            if (! $task->isDirty('status')) {
                return;
            }

            $task->completed_at = $task->status === Status::Done
                ? $task->completed_at ?? now()
                : null;
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Limit the query to the Tasks the board shows unless "Show all" is on: every Task outside Done, and the Done Tasks completed within
     * the Done window.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function shownOnBoard(Builder $query): void
    {
        $query->where(fn (Builder $query): Builder => $query
            ->where('status', '!=', Status::Done)
            ->orWhere('completed_at', '>=', now()->subDays(self::DONE_WINDOW_DAYS))
        );
    }

    /**
     * Get the Project the Task belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the user who created the Task. Null once their account has been deleted.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * Get the Task Identifier: the Project's Key and the Task's number, e.g. OPT-42.
     *
     * @return Attribute<string, never>
     */
    protected function identifier(): Attribute
    {
        return Attribute::get(fn (): string => "{$this->project->key}-{$this->number}");
    }
}
