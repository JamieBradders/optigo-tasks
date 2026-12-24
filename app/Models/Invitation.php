<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $project_id
 * @property string $email Stored in lowercase, so it compares with account emails regardless of case.
 * @property string $token The secret in the Invitation's link.
 * @property CarbonImmutable $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['email'])]
class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    /**
     * How long an Invitation can be accepted after it is sent or resent.
     */
    public const int DAYS_VALID = 7;

    /**
     * Give each new Invitation a secret token and its 7 days.
     */
    protected static function booted(): void
    {
        static::creating(function (Invitation $invitation): void {
            $invitation->token ??= Str::random(48);
            $invitation->expires_at ??= now()->addDays(self::DAYS_VALID);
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
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Store the email in lowercase.
     *
     * @return Attribute<string, string>
     */
    protected function email(): Attribute
    {
        return Attribute::set(fn (string $email): string => Str::lower(trim($email)));
    }

    /**
     * Get the Project the Invitation is for.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Restart the Invitation's 7 days. Its link stays the same.
     */
    public function renew(): void
    {
        $this->expires_at = now()->addDays(self::DAYS_VALID);
        $this->save();
    }

    /**
     * Determine whether the Invitation's 7 days have run out.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Get how many days the Invitation has left, rounded up, or 0 once it has expired.
     */
    public function daysLeft(): int
    {
        return max(0, (int) ceil(now()->diffInDays($this->expires_at)));
    }

    /**
     * Determine whether the given user's account has the email the Invitation was sent to.
     */
    public function isAddressedTo(User $user): bool
    {
        return Str::lower($user->email) === $this->email;
    }

    /**
     * Make the user a Member of the Invitation's Project, which uses the Invitation up.
     */
    public function accept(User $user): Project
    {
        return DB::transaction(function () use ($user): Project {
            $this->project->members()->syncWithoutDetaching([$user->getKey()]);
            $this->delete();

            return $this->project;
        });
    }

    /**
     * Get the link the invited person follows to accept the Invitation.
     */
    public function url(): string
    {
        return route('invitations.show', $this->token);
    }
}
