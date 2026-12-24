<?php

namespace App\Concerns;

use App\Models\Category;
use App\Models\Project;

trait ListsProjectCategories
{
    /**
     * Get the Project's Categories by name, for its settings and the detail dialog's Category picker. Only this Project's Categories
     * are offered.
     *
     * @return array<int, array{id: int, name: string, color: string}>
     */
    private function projectCategories(Project $project): array
    {
        return $project->categories()
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => $this->categoryChip($category))
            ->all();
    }

    /**
     * Get a Category as a chip shows it.
     *
     * @return array{id: int, name: string, color: string}
     */
    private function categoryChip(Category $category): array
    {
        return [
            ...$category->only(['id', 'name']),
            'color' => $category->color->value,
        ];
    }
}
