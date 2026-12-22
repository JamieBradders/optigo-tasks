<?php

namespace App\Http\Requests;

use App\Enums\Status;
use App\Models\Task;
use App\Rules\DoesNotEmbedImages;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateTaskRequest extends FormRequest
{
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
            'description' => ['sometimes', 'nullable', 'string', 'max:65535', new DoesNotEmbedImages],
            'status' => ['sometimes', 'required', Rule::enum(Status::class)],
            'assignee_ids' => ['sometimes', 'array'],
            'assignee_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('project_user', 'user_id')->where('project_id', $this->task()->project_id),
            ],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('categories', 'id')->where('project_id', $this->task()->project_id),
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
            'assignee_ids.*.exists' => __('Only members of this project can be assigned.'),
            'category_ids.*.exists' => __('Only this project\'s categories can be applied.'),
        ];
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
