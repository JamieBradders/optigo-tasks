<?php

use App\Enums\CategoryColor;
use App\Models\Category;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('a member creates a category in the project settings', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($member)->post(route('projects.categories.store', $project), [
        'name' => 'Bug',
        'color' => 'red',
    ]);

    $response->assertRedirect(route('projects.categories.index', $project));
    expect($project->categories()->sole())
        ->name->toBe('Bug')
        ->color->toBe(CategoryColor::Red);
});

test('a category name already used in the project is refused, ignoring case', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    Category::factory()->for($project)->create(['name' => 'Bug']);

    $response = $this->actingAs($member)->post(route('projects.categories.store', $project), [
        'name' => 'BUG',
        'color' => 'blue',
    ]);

    $response->assertInvalid(['name' => 'This project already has a category called BUG.']);
    expect($project->categories()->count())->toBe(1);
});

test('a category name is compared ignoring case in letters beyond a to z too', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    Category::factory()->for($project)->create(['name' => 'Öl']);

    $response = $this->actingAs($member)->post(route('projects.categories.store', $project), [
        'name' => 'öL',
        'color' => 'blue',
    ]);

    $response->assertInvalid(['name' => 'This project already has a category called öL.']);
    expect($project->categories()->count())->toBe(1);
});

test('a category may share its name with one in another project', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    Category::factory()->create(['name' => 'Bug']);

    $response = $this->actingAs($member)->post(route('projects.categories.store', $project), [
        'name' => 'Bug',
        'color' => 'blue',
    ]);

    $response->assertRedirect(route('projects.categories.index', $project));
    expect($project->categories()->sole()->name)->toBe('Bug');
});

test('a colour outside the palette is refused', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();

    $response = $this->actingAs($member)->post(route('projects.categories.store', $project), [
        'name' => 'Bug',
        'color' => 'chartreuse',
    ]);

    $response->assertInvalid('color');
    expect($project->categories()->exists())->toBeFalse();
});

test('non-members get a 404 when creating a category', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();

    $response = $this->actingAs($user)->post(route('projects.categories.store', $project), [
        'name' => 'Bug',
        'color' => 'red',
    ]);

    $response->assertNotFound();
    expect($project->categories()->exists())->toBeFalse();
});

test('a member renames and recolours a category', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $category = Category::factory()->for($project)->create(['name' => 'Bug', 'color' => CategoryColor::Red]);

    $response = $this->actingAs($member)->patch(route('projects.categories.update', [$project, $category]), [
        'name' => 'Defect',
        'color' => 'amber',
    ]);

    $response->assertRedirect(route('projects.categories.index', $project));
    expect($category->fresh())
        ->name->toBe('Defect')
        ->color->toBe(CategoryColor::Amber);
});

test('a category can be renamed to a different case of its own name', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $category = Category::factory()->for($project)->create(['name' => 'bug']);

    $response = $this->actingAs($member)->patch(route('projects.categories.update', [$project, $category]), [
        'name' => 'Bug',
        'color' => $category->color->value,
    ]);

    $response->assertRedirect(route('projects.categories.index', $project));
    expect($category->fresh()->name)->toBe('Bug');
});

test('renaming a category to the name of another in the project is refused, ignoring case', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    Category::factory()->for($project)->create(['name' => 'Bug']);
    $category = Category::factory()->for($project)->create(['name' => 'Feature']);

    $response = $this->actingAs($member)->patch(route('projects.categories.update', [$project, $category]), [
        'name' => 'bug',
        'color' => $category->color->value,
    ]);

    $response->assertInvalid(['name' => 'This project already has a category called bug.']);
    expect($category->fresh()->name)->toBe('Feature');
});

test("a category cannot be changed through another project's url", function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $otherCategory = Category::factory()->create(['name' => 'Bug']);

    $response = $this->actingAs($member)->patch(route('projects.categories.update', [$project, $otherCategory]), [
        'name' => 'Defect',
        'color' => 'red',
    ]);

    $response->assertNotFound();
    expect($otherCategory->fresh()->name)->toBe('Bug');
});

test('deleting a category removes it from every task that has it, leaving the tasks', function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $bug = Category::factory()->for($project)->create();
    $urgent = Category::factory()->for($project)->create();
    $loginBug = Task::factory()->for($project)->hasAttached([$bug, $urgent], [], 'categories')->create(['title' => 'Fix the login bug']);
    $crash = Task::factory()->for($project)->hasAttached($bug, [], 'categories')->create();

    $response = $this->actingAs($member)->delete(route('projects.categories.destroy', [$project, $bug]));

    $response->assertRedirect(route('projects.categories.index', $project));
    $this->assertModelMissing($bug);
    expect($loginBug->fresh())->title->toBe('Fix the login bug')
        ->and($loginBug->categories()->pluck('categories.id')->all())->toBe([$urgent->id])
        ->and($crash->fresh()->categories()->exists())->toBeFalse();
});

test("a category cannot be deleted through another project's url", function () {
    $member = User::factory()->create();
    $project = Project::factory()->hasAttached($member, [], 'members')->create();
    $otherCategory = Category::factory()->create();

    $response = $this->actingAs($member)->delete(route('projects.categories.destroy', [$project, $otherCategory]));

    $response->assertNotFound();
    $this->assertModelExists($otherCategory);
});
