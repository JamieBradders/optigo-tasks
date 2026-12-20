<?php

namespace App\Http\Requests;

use App\Models\Comment;
use App\Rules\DoesNotEmbedImages;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateCommentRequest extends FormRequest
{
    /**
     * Only the Comment's author may edit it.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->comment());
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
     * Get the Comment being edited.
     */
    public function comment(): Comment
    {
        $comment = $this->route('comment');

        abort_unless($comment instanceof Comment, 404);

        return $comment;
    }
}
