<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateDoneColumnRequest extends FormRequest
{
    /**
     * Only the Project's Members may change how its board shows the Done column.
     */
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->project());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'show_all' => ['required', 'boolean'],
        ];
    }

    /**
     * Get the Project whose board is being changed.
     */
    public function project(): Project
    {
        $project = $this->route('project');

        abort_unless($project instanceof Project, 404);

        return $project;
    }
}
