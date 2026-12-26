<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Mail\EmailDelivery;
use App\Mail\TestMail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;

class TestEmailController extends Controller
{
    private const int MAX_EMAILS = 5;

    private const int DECAY_MINUTES = 10;

    /**
     * Send the user a test email, and tell them what is wrong if that fails.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $key = "test-email:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, self::MAX_EMAILS)) {
            return $this->returnToProfile('error', __('You have sent several test emails already. Try again in :minutes minutes.', [
                'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
            ]));
        }

        RateLimiter::hit($key, self::DECAY_MINUTES * 60);

        $failure = EmailDelivery::attempt(fn () => Mail::to($user->email)->send(new TestMail));

        return $failure === null
            ? $this->returnToProfile('success', __('Test email sent to :email.', ['email' => $user->email]))
            : $this->returnToProfile('error', __('The test email could not be sent. :reason', ['reason' => $failure->explanation()]));
    }

    private function returnToProfile(string $toastType, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => $toastType, 'message' => $message]);

        return to_route('profile.edit');
    }
}
