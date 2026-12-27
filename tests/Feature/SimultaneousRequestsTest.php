<?php

use App\Enums\Status;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Fortify\Features;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/*
 * Each test uses a real SQLite file, as an install does, because the usual in-memory database cannot be shared with a second process. That
 * process stands in for another person's request which is partway through saving when the test's own request arrives.
 */
beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/optigo-tasks-simultaneous-'.Str::random(12);
    File::makeDirectory($this->directory);
    File::put("{$this->directory}/database.sqlite", '');

    $this->usualConnection = DB::getDefaultConnection();
    config(['database.connections.shared' => [
        ...config('database.connections.sqlite'),
        'database' => "{$this->directory}/database.sqlite",
    ]]);
    DB::setDefaultConnection('shared');
    $this->artisan('migrate')->assertSuccessful();
});

afterEach(function () {
    DB::purge('shared');
    DB::setDefaultConnection($this->usualConnection);
    File::deleteDirectory($this->directory);
});

/**
 * Start another request that has made the given change but takes another half a second to finish saving it.
 */
function startSavingElsewhere(string $sql): Process
{
    $process = new Process([(new PhpExecutableFinder)->find(), '-r', <<<'PHP'
        $database = new PDO('sqlite:'.$argv[1]);
        $database->exec('BEGIN IMMEDIATE');
        $database->exec($argv[2]);
        echo 'saving';
        usleep(500_000);
        $database->exec('COMMIT');
        PHP, '--', test()->directory.'/database.sqlite', $sql]);
    $process->start();
    $process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'saving'));

    return $process;
}

test('dragging a task while someone else is moving it waits, then wins', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);
    $lastTodo = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 1]);

    $otherMove = startSavingElsewhere("UPDATE tasks SET status = 'done', position = 0, completed_at = CURRENT_TIMESTAMP WHERE id = {$task->id}");
    $response = $this->actingAs($user)->patch(route('projects.tasks.position.update', [$project, $task]), [
        'status' => 'todo',
        'after_task_id' => $lastTodo->id,
    ]);

    $response->assertRedirect(route('projects.show', $project));
    expect($otherMove->wait())->toBe(0)
        ->and($project->tasks()->where('status', Status::Todo)->orderBy('position')->pluck('position', 'id')->all())
        ->toBe([$lastTodo->id => 0, $task->id => 1])
        ->and($task->fresh()->completed_at)->toBeNull();
});

test('choosing a status while someone else is moving the task waits, then wins', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create(['status' => Status::Todo, 'position' => 0]);

    $otherMove = startSavingElsewhere("UPDATE tasks SET status = 'done', position = 0, completed_at = CURRENT_TIMESTAMP WHERE id = {$task->id}");
    $response = $this->actingAs($user)->patch(route('projects.tasks.update', [$project, $task]), ['status' => 'todo']);

    $response->assertRedirect(route('projects.tasks.show', [$project, $task]));
    expect($otherMove->wait())->toBe(0)
        ->and($task->fresh())
        ->status->toBe(Status::Todo)
        ->completed_at->toBeNull();
});

test('deleting an account while someone joins one of its projects waits, then is refused', function () {
    $user = User::factory()->create();
    $colleague = User::factory()->create();
    $project = Project::factory()->for($user, 'owner')->create(['name' => 'Apollo']);

    $joining = startSavingElsewhere("INSERT INTO project_user (project_id, user_id) VALUES ({$project->id}, {$colleague->id})");
    $response = $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

    $response->assertInvalid(['projects' => 'Apollo']);
    expect($joining->wait())->toBe(0);
    $this->assertModelExists($user);
    $this->assertModelExists($project);
});

test('deleting an account while someone else saves an unrelated change waits, then succeeds', function () {
    $user = User::factory()->create();
    $task = Task::factory()->create(['title' => 'Write the notes']);

    $otherChange = startSavingElsewhere("UPDATE tasks SET title = 'Write the release notes' WHERE id = {$task->id}");
    $response = $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

    $response->assertSessionHasNoErrors()->assertRedirect(route('home'));
    expect($otherChange->wait())->toBe(0)
        ->and($task->fresh()->title)->toBe('Write the release notes');
    $this->assertModelMissing($user);
});

test('signing up while someone else claims a new install waits, then is refused', function () {
    $this->skipUnlessFortifyHas(Features::registration());

    $otherSignUp = startSavingElsewhere("INSERT INTO users (name, email, password) VALUES ('Sam', 'sam@example.com', 'hashed')");
    $response = $this->post(route('register.store'), [
        'name' => 'Alex',
        'email' => 'alex@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertForbidden()->assertSee('Registration is by invitation only.');
    $this->assertGuest();
    expect($otherSignUp->wait())->toBe(0)
        ->and(User::pluck('email')->all())->toBe(['sam@example.com']);
});
