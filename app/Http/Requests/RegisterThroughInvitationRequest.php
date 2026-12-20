<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\Invitation;
use App\Models\User;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RegisterThroughInvitationRequest extends FormRequest
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Anyone holding an unexpired Invitation may sign up through it, even while public registration is closed.
     */
    public function authorize(): Response
    {
        return Gate::inspect('register', $this->invitation());
    }

    /**
     * Prepare the data for validation. The account always takes the email the Invitation was sent to, whatever was submitted.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(['email' => $this->invitation()->email]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->nameRules(),
            'email' => [
                function (string $attribute, string $email, Closure $fail): void {
                    if (User::query()->withEmail($email)->exists()) {
                        $fail(__('An account with this email already exists. Log in to accept the invitation.'));
                    }
                },
            ],
            'password' => $this->passwordRules(),
        ];
    }

    /**
     * Get the Invitation being signed up through.
     */
    public function invitation(): Invitation
    {
        $invitation = $this->route('invitation');

        abort_unless($invitation instanceof Invitation, 404);

        return $invitation;
    }
}
