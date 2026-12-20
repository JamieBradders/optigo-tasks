<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class StoreImageRequest extends FormRequest
{
    /**
     * Only the Project's Members may upload images to it.
     */
    public function authorize(): Response
    {
        return Gate::inspect('view', $this->project());
    }

    /**
     * Get the validation rules that apply to the request. Only image types every browser can show are accepted: SVG is refused because it
     * can carry scripts, and HEIC because most browsers cannot display it. Images may be up to 10 MB.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'image' => ['required', 'file', 'mimes:png,jpg,jpeg,gif,webp,avif', 'max:10240'],
        ];
    }

    /**
     * Get the custom messages for validation errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.mimes' => 'Images must be PNG, JPEG, GIF, WebP or AVIF files.',
            'image.max' => 'Images may not be larger than 10 MB.',
        ];
    }

    /**
     * Get the Project the image is uploaded to.
     */
    public function project(): Project
    {
        $project = $this->route('project');

        abort_unless($project instanceof Project, 404);

        return $project;
    }
}
