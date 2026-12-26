<?php

namespace App\Models;

use App\Mail\EmailDelivery;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use SensitiveParameter;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property int|null $last_visited_project_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * Email the user a link to choose a new password. A failure is only logged, as telling the visitor would show that the account exists.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        EmailDelivery::attempt(fn () => $this->notify(new ResetPassword($token)));
    }

    /**
     * Determine whether public registration is open: always while the install has no users, and afterwards only when configured.
     */
    public static function registrationIsOpen(): bool
    {
        return config('optigo.open_registration') || static::query()->doesntExist();
    }

    /**
     * Limit the query to the account with the given email, ignoring case, as Invitations compare emails.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withEmail(Builder $query, string $email): void
    {
        $query->whereRaw('lower(users.email) = ?', [Str::lower($email)]);
    }

    /**
     * Get the Projects the user is a Member of.
     *
     * @return BelongsToMany<Project, $this>
     */
    public function projects(): BelongsToMany
    {
        return $this->belongsToMany(Project::class)->withTimestamps();
    }

    /**
     * Get the Projects the user is the Owner of.
     *
     * @return HasMany<Project, $this>
     */
    public function ownedProjects(): HasMany
    {
        return $this->hasMany(Project::class, 'owner_id');
    }

    /**
     * Get the Projects the user owns that have other Members, by name. They must be transferred before the user's account can be deleted.
     *
     * @return HasMany<Project, $this>
     */
    public function ownedProjectsWithOtherMembers(): HasMany
    {
        return $this->ownedProjects()
            ->whereHas('members', fn (Builder $query): Builder => $query->whereKeyNot($this->getKey()))
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * Get the Tasks the user is an Assignee of, across every Project.
     *
     * @return BelongsToMany<Task, $this>
     */
    public function assignedTasks(): BelongsToMany
    {
        return $this->belongsToMany(Task::class)->withTimestamps();
    }

    /**
     * Get the Project whose board the user visited last.
     *
     * @return BelongsTo<Project, $this>
     */
    public function lastVisitedProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'last_visited_project_id');
    }

    /**
     * Get the Project the user should land on: the last-visited one while they are still a Member, otherwise any of their Projects.
     */
    public function landingProject(): ?Project
    {
        if ($this->last_visited_project_id !== null) {
            $lastVisitedProject = $this->projects()->whereKey($this->last_visited_project_id)->first();

            if ($lastVisitedProject !== null) {
                return $lastVisitedProject;
            }
        }

        return $this->projects()->orderBy('name')->orderBy('projects.id')->first();
    }
}
