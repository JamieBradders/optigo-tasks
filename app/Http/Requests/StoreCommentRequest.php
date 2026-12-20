<?php

namespace App\Http\Requests;

use App\Models\Comment;
use App\Models\Task;
use App\Rules\DoesNotEmbedImages;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreCommentRequest extends FormRequest
{
    /**
     * Only the Project's Members may comment on its Tasks.
     */
    public function authorize(): Response
    {
        return Gate::inspect('create', [Comment::class, $this->task()]);
    }

    /**
     * Get the validation rules that apply to the request. The body is Markdown, as long as a Task description may be.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:65535', new DoesNotEmbedImages],
        ];
    }

    /**
     * Get the Task being commented on.
     */
    public function task(): Task
    {
        $task = $this->route('task');

        abort_unless($task instanceof Task, 404);

        return $task;
    }
}
