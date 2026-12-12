<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;

test('a member permanently deletes a task and is returned to the board', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $otherTask = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->delete(route('projects.tasks.destroy', [$project, $task]));

    $response->assertRedirect(route('projects.show', $project));
    $response->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Task deleted.']);
    $this->assertModelMissing($task);
    $this->assertModelExists($otherTask);
});

test('a task cannot be deleted through another project', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'OPT']);
    $otherProject = Project::factory()->hasAttached($user, [], 'members')->create(['key' => 'WEB']);
    $otherTask = Task::factory()->for($otherProject)->create();

    $response = $this->actingAs($user)->delete('/projects/OPT/tasks/1');

    $response->assertNotFound();
    $this->assertModelExists($otherTask);
});

test('non-members cannot delete tasks and get a 404', function () {
    $user = User::factory()->create();
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->actingAs($user)->delete(route('projects.tasks.destroy', [$project, $task]));

    $response->assertNotFound();
    $this->assertModelExists($task);
});

test('guests are redirected to the login page', function () {
    $project = Project::factory()->create();
    $task = Task::factory()->for($project)->create();

    $response = $this->delete(route('projects.tasks.destroy', [$project, $task]));

    $response->assertRedirect(route('login'));
    $this->assertModelExists($task);
});
