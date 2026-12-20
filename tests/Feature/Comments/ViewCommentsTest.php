<?php

use App\Models\Comment;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

test('a task lists its comments oldest first, with their authors and whether they were edited', function () {
    $this->travelTo('2026-12-12 12:00:00');
    $user = User::factory()->create(['name' => 'Grace Hopper']);
    $colleague = User::factory()->create(['name' => 'Ada Lovelace']);
    $project = Project::factory()->hasAttached([$user, $colleague], [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $reply = Comment::factory()->for($task)->for($user, 'author')->create([
        'body' => 'Reviewed and **approved**.',
        'created_at' => now()->subHour(),
        'edited_at' => now()->subMinutes(30),
    ]);
    $question = Comment::factory()->for($task)->for($colleague, 'author')->create([
        'body' => 'Can someone review the draft?',
        'created_at' => now()->subHours(3),
    ]);

    $response = $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('comments', [
            [
                'id' => $question->id,
                'body' => 'Can someone review the draft?',
                'author' => ['id' => $colleague->id, 'name' => 'Ada Lovelace'],
                'created_at' => '2026-12-12T09:00:00+00:00',
                'created_at_diff' => '3 hours ago',
                'is_edited' => false,
                'can' => ['update' => false, 'delete' => false],
            ],
            [
                'id' => $reply->id,
                'body' => 'Reviewed and **approved**.',
                'author' => ['id' => $user->id, 'name' => 'Grace Hopper'],
                'created_at' => '2026-12-12T11:00:00+00:00',
                'created_at_diff' => '1 hour ago',
                'is_edited' => true,
                'can' => ['update' => true, 'delete' => true],
            ],
        ])
    );
});

test('the owner may delete but not edit other members\' comments', function () {
    $owner = User::factory()->create();
    $project = Project::factory()->for($owner, 'owner')->create();
    $task = Task::factory()->for($project)->create();
    Comment::factory()->for($task)->create();

    $response = $this->actingAs($owner)->get(route('projects.tasks.show', [$project, $task]));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('comments.0.can', ['update' => false, 'delete' => true])
    );
});

test('a comment whose author deleted their account shows no author', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    Comment::factory()->for($task)->create(['author_id' => null]);

    $response = $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]));

    $response->assertInertia(fn (Assert $page) => $page
        ->where('comments.0.author', null)
        ->where('comments.0.can', ['update' => false, 'delete' => false])
    );
});

test('the comments of other tasks are not listed', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    Comment::factory()->for(Task::factory()->for($project))->create();

    $response = $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]));

    $response->assertInertia(fn (Assert $page) => $page->where('comments', []));
});

test('listing comments takes the same number of queries however many there are', function () {
    $user = User::factory()->create();
    $project = Project::factory()->hasAttached($user, [], 'members')->create();
    $task = Task::factory()->for($project)->create();
    $countQueries = function () use ($user, $project, $task): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($user)->get(route('projects.tasks.show', [$project, $task]))->assertOk();

        return count(DB::getQueryLog());
    };
    Comment::factory()->for($task)->create();
    $countQueries(); // The first visit also records the last-visited Project, so the counts compare later visits.
    $queriesForOneComment = $countQueries();

    Comment::factory()->count(4)->for($task)->create();

    expect($countQueries())->toBe($queriesForOneComment);
});
