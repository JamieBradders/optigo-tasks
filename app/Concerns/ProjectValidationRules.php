<?php

namespace App\Concerns;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

trait ProjectValidationRules
{
    /**
     * Get the validation rules used to validate a Project's name and Key.
     *
     * @return array<string, array<int, Unique|ValidationRule|array<mixed>|string>>
     */
    protected function projectRules(?Project $project = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'key' => $this->keyRules($project),
        ];
    }

    /**
     * Get the validation rules used to validate a Project's Key: a letter followed by one to four letters or digits.
     *
     * @return array<int, Unique|ValidationRule|array<mixed>|string>
     */
    protected function keyRules(?Project $project = null): array
    {
        return [
            'required',
            'string',
            'regex:/^[A-Z][A-Z0-9]{1,4}$/',
            $project === null
                ? Rule::unique(Project::class)
                : Rule::unique(Project::class)->ignore($project),
        ];
    }

    /**
     * Get the custom messages for the Project validation rules.
     *
     * @return array<string, string>
     */
    protected function projectMessages(): array
    {
        return [
            'key.regex' => 'The key must be 2 to 5 characters: a letter followed by letters or numbers.',
            'key.unique' => 'Another project already uses this key.',
        ];
    }
}
