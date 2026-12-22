<?php

namespace App\Http\Requests;

use App\Concerns\TaskValidationRules;
use App\Enums\Status;
use App\Models\Task;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
    use TaskValidationRules;

    /**
     * Only the Project's Members may change its Tasks.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->task());
    }

    /**
     * Get the validation rules that apply to the request. Each field is optional, so the dialog can save one change at a time. The
     * Assignees and Categories are each sent as the Task's whole new set, and only the Task's Project's Members and Categories may be
     * among them.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', ...$this->taskDescriptionRules()],
            'status' => ['sometimes', 'required', Rule::enum(Status::class)],
            ...$this->taskAssigneeAndCategoryRules($this->task()->project),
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
     * Get the Task being changed.
     */
    public function task(): Task
    {
        $task = $this->route('task');

        abort_unless($task instanceof Task, 404);

        return $task;
    }
}
