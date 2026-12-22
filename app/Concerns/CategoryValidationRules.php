<?php

namespace App\Concerns;

use App\Enums\CategoryColor;
use App\Models\Category;
use App\Models\Project;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

trait CategoryValidationRules
{
    /**
     * Get the validation rules used to validate a Category's name, which must be unique within its Project, ignoring case. A Category
     * being renamed may keep its own name.
     *
     * @return array<int, ValidationRule|Closure|string>
     */
    protected function categoryNameRules(Project $project, ?Category $category = null): array
    {
        return [
            'bail',
            'required',
            'string',
            'max:50',
            function (string $attribute, string $name, Closure $fail) use ($project, $category): void {
                $isTaken = $project->categories()
                    ->where('lowercase_name', Str::lower($name))
                    ->when($category !== null, fn (Builder $query): Builder => $query->whereKeyNot($category->getKey()))
                    ->exists();

                if ($isTaken) {
                    $fail(__('This project already has a category called :name.', ['name' => $name]));
                }
            },
        ];
    }

    /**
     * Get the validation rules used to validate a Category's colour, which must come from the palette.
     *
     * @return array<int, Enum|string>
     */
    protected function categoryColorRules(): array
    {
        return ['required', Rule::enum(CategoryColor::class)];
    }
}
