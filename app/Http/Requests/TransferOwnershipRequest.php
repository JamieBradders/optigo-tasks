<?php

namespace App\Http\Requests;

use App\Models\Project;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class TransferOwnershipRequest extends FormRequest
{
    /**
     * Only the Project's Owner may hand it to someone else.
     */
    public function authorize(): Response
    {
        return Gate::inspect('transferOwnership', $this->project());
    }

    /**
     * Get the validation rules that apply to the request. The new Owner must be another current Member.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'owner_id' => [
                'bail',
                'required',
                'integer',
                function (string $attribute, int|string $ownerId, Closure $fail): void {
                    $newOwner = $this->project()->members()->find($ownerId);

                    if ($newOwner === null) {
                        $fail(__('Only a current member can own the project.'));
                    } elseif ($this->project()->isOwnedBy($newOwner)) {
                        $fail(__('You already own this project.'));
                    }
                },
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
            'owner_id.required' => __('Choose the member who should own the project.'),
        ];
    }

    /**
     * Get the Project whose ownership is being transferred.
     */
    public function project(): Project
    {
        $project = $this->route('project');

        abort_unless($project instanceof Project, 404);

        return $project;
    }
}
