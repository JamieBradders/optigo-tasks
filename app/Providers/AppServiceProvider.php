<?php

namespace App\Providers;

use App\Mail\SmtpTransport;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();

        Mail::extend('smtp', fn (): SmtpTransport => new SmtpTransport(config('mail.mailers.smtp')));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Limit how often actions that a script could abuse can be repeated. Every attempt counts, including those refused by validation.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('invitation-sign-ups', fn (Request $request): Limit => Limit::perMinute(10)
            ->by($request->ip())
            ->response($this->refuseOnField('email')));

        RateLimiter::for('invitations', fn (Request $request): Limit => Limit::perMinutes(10, 20)
            ->by($request->user()?->getAuthIdentifier())
            // Resending is a menu item, with no field to show an error below.
            ->response($request->routeIs('projects.invitations.resend') ? $this->refuseWithToast() : $this->refuseOnField('email')));

        RateLimiter::for('image-uploads', fn (Request $request): Limit => Limit::perMinutes(10, 60)
            ->by($request->user()?->getAuthIdentifier())
            ->response($this->refuseOnField('image')));
    }

    /**
     * Refuse a request that is over a limit with a validation error, so the form it came from stays open and keeps what was typed.
     *
     * @return Closure(Request, array<string, int>): never
     */
    private function refuseOnField(string $field): Closure
    {
        return fn (Request $request, array $headers): never => throw ValidationException::withMessages([
            $field => $this->tooManyAttemptsMessage($headers['Retry-After']),
        ])->status(429);
    }

    /**
     * Refuse a request that is over a limit with a toast, for actions that have no form.
     *
     * @return Closure(Request, array<string, int>): RedirectResponse
     */
    private function refuseWithToast(): Closure
    {
        return function (Request $request, array $headers): RedirectResponse {
            Inertia::flash('toast', ['type' => 'error', 'message' => $this->tooManyAttemptsMessage($headers['Retry-After'])]);

            return back();
        };
    }

    private function tooManyAttemptsMessage(int $secondsToWait): string
    {
        return trans_choice(
            'Too many attempts. Please try again in :count minute.|Too many attempts. Please try again in :count minutes.',
            max(1, (int) ceil($secondsToWait / 60)),
        );
    }
}
