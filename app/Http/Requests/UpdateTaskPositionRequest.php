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
     * Get the validation rules that apply to the request. The position is the Task's zero-based index in its new Status column.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(Status::class)],
            'position' => ['required', 'integer', 'min:0'],
        ];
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
