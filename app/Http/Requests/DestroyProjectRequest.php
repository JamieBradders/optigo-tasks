<?php

namespace App\Http\Requests;

use App\Models\Project;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class DestroyProjectRequest extends FormRequest
{
    /**
     * Only the Project's Owner may delete it.
     */
    public function authorize(): Response
    {
        return Gate::inspect('delete', $this->project());
    }

    /**
     * Get the validation rules that apply to the request. The Owner confirms by typing the Project's exact name.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value !== $this->project()->name) {
                        $fail('Type the project name exactly as shown to confirm.');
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
            'name.required' => 'Type the project name to confirm.',
        ];
    }

    /**
     * Get the Project being deleted.
     */
    public function project(): Project
    {
        $project = $this->route('project');

        abort_unless($project instanceof Project, 404);

        return $project;
    }
}
