<?php

namespace App\Http\Controllers;

use App\Concerns\ListsProjectCategories;
use App\Concerns\ShowsProjectSettings;
use App\Enums\CategoryColor;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    use ListsProjectCategories, ShowsProjectSettings;

    /**
     * Show the Categories tab of the Project's settings, where any Member can manage them.
     */
    public function index(Project $project): Response
    {
        Gate::authorize('view', $project);

        return $this->showSettingsTab('projects/categories', $project, [
            'categories' => $this->projectCategories($project),
            'categoryColors' => CategoryColor::options(),
            'nextCategoryColor' => $project->nextCategoryColor()->value,
        ]);
    }

    /**
     * Add a Category to the Project from its settings.
     */
    public function store(StoreCategoryRequest $request, Project $project): RedirectResponse
    {
        $category = $project->categories()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category :name created.', ['name' => $category->name])]);

        return to_route('projects.categories.index', $project);
    }

    /**
     * Rename or recolour the Category. Its Tasks show the change wherever it appears.
     */
    public function update(UpdateCategoryRequest $request, Project $project, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category :name updated.', ['name' => $category->name])]);

        return to_route('projects.categories.index', $project);
    }

    /**
     * Delete the Category, which removes it from every Task that has it. The Tasks themselves are unaffected.
     */
    public function destroy(Project $project, Category $category): RedirectResponse
    {
        Gate::authorize('delete', $category);

        $category->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Category :name deleted.', ['name' => $category->name])]);

        return to_route('projects.categories.index', $project);
    }
}
