<?php

namespace App\Concerns;

use App\Models\Project;
use App\Rules\DoesNotEmbedImages;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

trait TaskValidationRules
{
    /**
     * Get the validation rules used to validate a Task's Markdown description, which may be empty but may not embed images.
     *
     * @return array<int, ValidationRule|string>
     */
    protected function taskDescriptionRules(): array
    {
        return ['nullable', 'string', 'max:65535', new DoesNotEmbedImages];
    }

    /**
     * Get the validation rules used to validate a Task's Assignees and Categories, each sent as the Task's whole set. Only the Project's
     * Members and Categories may be among them.
     *
     * @return array<string, array<int, Exists|string>>
     */
    protected function taskAssigneeAndCategoryRules(Project $project): array
    {
        return [
            'assignee_ids' => ['sometimes', 'array'],
            'assignee_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('project_user', 'user_id')->where('project_id', $project->id),
            ],
            'category_ids' => ['sometimes', 'array'],
            'category_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('categories', 'id')->where('project_id', $project->id),
            ],
        ];
    }

    /**
     * Get the messages for an Assignee or Category from outside the Project.
     *
     * @return array<string, string>
     */
    protected function taskAssigneeAndCategoryMessages(): array
    {
        return [
            'assignee_ids.*.exists' => __('Only members of this project can be assigned.'),
            'category_ids.*.exists' => __('Only this project\'s categories can be applied.'),
        ];
    }
}
