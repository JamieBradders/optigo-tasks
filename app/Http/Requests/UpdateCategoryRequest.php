<?php

namespace App\Http\Requests;

use App\Concerns\CategoryValidationRules;
use App\Models\Category;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateCategoryRequest extends FormRequest
{
    use CategoryValidationRules;

    /**
     * Any of the Project's Members may rename or recolour its Categories.
     */
    public function authorize(): Response
    {
        return Gate::inspect('update', $this->category());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => $this->categoryNameRules($this->category()->project, $this->category()),
            'color' => $this->categoryColorRules(),
        ];
    }

    /**
     * Get the Category being changed.
     */
    public function category(): Category
    {
        $category = $this->route('category');

        abort_unless($category instanceof Category, 404);

        return $category;
    }
}
