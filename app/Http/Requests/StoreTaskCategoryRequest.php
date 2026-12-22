<?php

namespace App\Http\Requests;

use App\Concerns\CategoryValidationRules;
use App\Models\Category;
use App\Models\Task;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreTaskCategoryRequest extends FormRequest
{
    use CategoryValidationRules;

    /**
     * Only a Member who may both change the Task and add Categories to its Project may create a Category from it.
     */
    public function authorize(): Response
    {
        $canUpdateTask = Gate::inspect('update', $this->task());

        return $canUpdateTask->allowed()
            ? Gate::inspect('create', [Category::class, $this->task()->project])
            : $canUpdateTask;
    }

    /**
     * Get the validation rules that apply to the request. Only a name is given: the colour is the palette's next one.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->categoryNameRules($this->task()->project),
        ];
    }

    /**
     * Get the Task the new Category is applied to.
     */
    public function task(): Task
    {
        $task = $this->route('task');

        abort_unless($task instanceof Task, 404);

        return $task;
    }
}
