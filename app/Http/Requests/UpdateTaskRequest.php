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
     * Get the validation rules that apply to the request. Each field is optional, so the dialog can save one change at a time.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:65535', new DoesNotEmbedImages],
            'status' => ['sometimes', 'required', Rule::enum(Status::class)],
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
