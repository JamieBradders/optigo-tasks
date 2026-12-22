<?php

namespace App\Http\Requests;

use App\Concerns\TaskValidationRules;
use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreTaskRequest extends FormRequest
{
    use TaskValidationRules;

    /**
     * Only the Project's Members may add Tasks to it.
     */
    public function authorize(): Response
    {
        return Gate::inspect('create', [Task::class, $this->project()]);
    }

    /**
     * Get the validation rules that apply to the request. The quick add sends only a title and a Status, while the Create Task dialog
     * may also send a description, Assignees and Categories.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['sometimes', ...$this->taskDescriptionRules()],
            'status' => ['required', Rule::enum(Status::class)],
            ...$this->taskAssigneeAndCategoryRules($this->project()),
        ];
    }

    /**
     * Get the custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->taskAssigneeAndCategoryMessages();
    }

    /**
     * Get the Project the Task is being added to.
     */
    public function project(): Project
    {
        $project = $this->route('project');

        abort_unless($project instanceof Project, 404);

        return $project;
    }
}
