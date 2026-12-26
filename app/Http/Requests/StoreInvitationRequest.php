<?php

namespace App\Http\Requests;

use App\Mail\EmailDelivery;
use App\Models\Invitation;
use App\Models\Project;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreInvitationRequest extends FormRequest
{
    /**
     * Only the Project's Owner may invite people.
     */
    public function authorize(): Response
    {
        return Gate::inspect('manageMembers', $this->project());
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => [
                'bail',
                'required',
                'string',
                'email',
                'max:255',
                function (string $attribute, string $email, Closure $fail): void {
                    if ($this->project()->members()->withEmail($email)->exists()) {
                        $fail(__(':email is already a member of this project.', ['email' => $email]));
                    }
                },
                Rule::unique(Invitation::class)->where('project_id', $this->project()->getKey()),
            ],
        ];
    }

    /**
     * Get the custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => EmailDelivery::isOn()
                ? __(':input has already been invited. Resend the invitation instead.')
                : __(':input has already been invited. Renew the invitation instead.'),
        ];
    }

    /**
     * Get the Project people are being invited to.
     */
    public function project(): Project
    {
        $project = $this->route('project');

        abort_unless($project instanceof Project, 404);

        return $project;
    }
}
