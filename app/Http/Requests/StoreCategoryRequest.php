<?php

namespace App\Http\Requests;

use App\Concerns\CategoryValidationRules;
use App\Models\Category;
use App\Models\Project;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreCategoryRequest extends FormRequest
{
    use CategoryValidationRules;

    /**
     * Any of the Project's Members may add a Category to it.
     */
    public function authorize(): Response
    {
        return Gate::inspect('create', [Category::class, $this->project()]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->categoryNameRules($this->project()),
            'color' => $this->categoryColorRules(),
        ];
    }

    /**
     * Get the Project the Category is being added to.
     */
    public function project(): Project
    {
        $project = $this->route('project');

        abort_unless($project instanceof Project, 404);

        return $project;
    }
}
