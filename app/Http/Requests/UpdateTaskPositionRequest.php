<?php

namespace App\Http\Requests;

use App\Enums\Status;
use App\Models\Task;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateTaskPositionRequest extends FormRequest
{
    /**
     * Only the Project's Members may move its Tasks.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->task());
    }

    /**
     * Get the validation rules that apply to the request. The after Task is the card the Task was dropped directly below, which must be
     * another Task in the same Project and the destination Status column; without one, the Task goes to the top of the column.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(Status::class)],
            'after_task_id' => [
                'nullable',
                'integer',
                Rule::exists(Task::class, 'id')
                    ->where('project_id', $this->task()->project_id)
                    ->where('status', $this->string('status')->value())
                    ->whereNot('id', $this->task()->getKey()),
            ],
        ];
    }

    /**
     * Get the Task the moved Task was dropped directly below, if any.
     */
    public function afterTask(): ?Task
    {
        return $this->filled('after_task_id')
            ? Task::query()->find($this->integer('after_task_id'))
            : null;
    }

    /**
     * Get the Task being moved.
     */
    public function task(): Task
    {
        $task = $this->route('task');

        abort_unless($task instanceof Task, 404);

        return $task;
    }
}
