<?php

use App\Enums\CategoryColor;
use App\Models\Category;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('a member applies several of the project\'s categories to a task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $bug = Category::factory()->for($project)->create();
    $urgent = Category::factory()->for($project)->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'category_ids' => [$bug->id, $urgent->id],
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->categories()->pluck('categories.id')->sort()->values()->all())->toBe([$bug->id, $urgent->id]);
});

test('a member removes one of a task\'s categories', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $bug = Category::factory()->for($project)->create();
    $urgent = Category::factory()->for($project)->create();
    $task = Task::factory()->for($project)->hasAttached([$bug, $urgent], [], 'categories')->create();

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'category_ids' => [$urgent->id],
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($task->categories()->pluck('categories.id')->all())->toBe([$urgent->id]);
});

test('applying a category from another project is refused', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create();
    $bug = Category::factory()->for($project)->create();
    $foreign = Category::factory()->for($otherProject)->create();
    $task = Task::factory()->for($project)->hasAttached($bug, [], 'categories')->create();

    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), [
        'category_ids' => [$bug->id, $foreign->id],
    ]);

    $response->assertInvalid(['category_ids.1' => 'Only this project\'s categories can be applied.']);
    expect($task->categories()->pluck('categories.id')->all())->toBe([$bug->id]);
});

test('a member creates a category from a task, which gets the next palette colour and is applied alongside the others', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Category::factory()->for($project)->create(['color' => CategoryColor::Violet]);
    $bug = Category::factory()->for($project)->create(['color' => CategoryColor::Blue]);
    $task = Task::factory()->for($project)->hasAttached($bug, [], 'categories')->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.categories.store', [$project, $task]), [
        'name' => 'Urgent',
    ]);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    $urgent = $project->categories()->where('name', 'Urgent')->sole();
    expect($urgent->color)->toBe(CategoryColor::Violet)
        ->and($task->categories()->pluck('categories.id')->sort()->values()->all())->toBe([$bug->id, $urgent->id]);
});

test('the first category created from a task gets the first palette colour', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();

    $this->actingAs($user)->post(route('projects.tasks.categories.store', [$project, $task]), [
        'name' => 'Urgent',
    ]);

    expect($task->categories()->sole())
        ->name->toBe('Urgent')
        ->color->toBe(CategoryColor::Red);
});

test('creating a category from a task with a name already used in the project is refused, ignoring case', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    Category::factory()->for($project)->create(['name' => 'Urgent']);
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.categories.store', [$project, $task]), [
        'name' => 'urgent',
    ]);

    $response->assertInvalid(['name' => 'This project already has a category called urgent.']);
    expect($project->categories()->count())->toBe(1)
        ->and($task->categories()->exists())->toBeFalse();
});

test('non-members get a 404 when creating a category from a task', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->post(route('projects.tasks.categories.store', [$project, $task]), [
        'name' => 'Urgent',
    ]);

    $response->assertNotFound();
    expect($project->categories()->exists())->toBeFalse();
});
