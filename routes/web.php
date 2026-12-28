<?php

use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\DoneColumnController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\InvitationAcceptanceController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectMemberController;
use App\Http\Controllers\ProjectMembershipController;
use App\Http\Controllers\ProjectOwnerController;
use App\Http\Controllers\TaskCategoryController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\TaskPositionController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('invitations/{invitation:token}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
Route::post('invitations/{invitation:token}/register', [InvitationAcceptanceController::class, 'register'])
    ->middleware(['guest', 'throttle:invitation-sign-ups'])
    ->name('invitations.register');

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation:token}/accept', [InvitationAcceptanceController::class, 'accept'])->name('invitations.accept');

    Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project:key}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('projects/{project:key}/settings', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::get('projects/{project:key}/settings/members', [ProjectMemberController::class, 'index'])->name('projects.members.index');
    Route::get('projects/{project:key}/settings/categories', [CategoryController::class, 'index'])->name('projects.categories.index');
    Route::patch('projects/{project:key}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project:key}', [ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::post('projects/{project:key}/images', [ImageController::class, 'store'])
        ->middleware('throttle:image-uploads')
        ->name('projects.images.store');
    // Image URLs are stored in Markdown, so they name the Project by its id, which never changes, rather than by its Key.
    Route::get('projects/{project:id}/images/{image}', [ImageController::class, 'show'])
        ->where('image', '[A-Za-z0-9]+\.[A-Za-z0-9]+')
        ->name('projects.images.show');
    Route::post('projects/{project:key}/invitations', [InvitationController::class, 'store'])
        ->middleware('throttle:invitations')
        ->name('projects.invitations.store');
    Route::post('projects/{project:key}/invitations/{invitation}/resend', [InvitationController::class, 'resend'])
        ->scopeBindings()
        ->middleware('throttle:invitations')
        ->name('projects.invitations.resend');
    Route::delete('projects/{project:key}/invitations/{invitation}', [InvitationController::class, 'destroy'])
        ->scopeBindings()
        ->name('projects.invitations.destroy');
    Route::delete('projects/{project:key}/members/{member}', [ProjectMemberController::class, 'destroy'])
        ->scopeBindings()
        ->name('projects.members.destroy');
    Route::put('projects/{project:key}/owner', [ProjectOwnerController::class, 'update'])->name('projects.owner.update');
    Route::delete('projects/{project:key}/membership', [ProjectMembershipController::class, 'destroy'])->name('projects.membership.destroy');
    Route::post('projects/{project:key}/categories', [CategoryController::class, 'store'])->name('projects.categories.store');
    Route::patch('projects/{project:key}/categories/{category}', [CategoryController::class, 'update'])
        ->scopeBindings()
        ->name('projects.categories.update');
    Route::delete('projects/{project:key}/categories/{category}', [CategoryController::class, 'destroy'])
        ->scopeBindings()
        ->name('projects.categories.destroy');
    Route::put('projects/{project:key}/done-column', [DoneColumnController::class, 'update'])->name('projects.done-column.update');

    Route::post('projects/{project:key}/tasks', [TaskController::class, 'store'])->name('projects.tasks.store');
    Route::get('projects/{project:key}/tasks/{task:number}', [TaskController::class, 'show'])->name('projects.tasks.show');
    Route::patch('projects/{project:key}/tasks/{task:number}', [TaskController::class, 'update'])->name('projects.tasks.update');
    Route::delete('projects/{project:key}/tasks/{task:number}', [TaskController::class, 'destroy'])->name('projects.tasks.destroy');
    Route::post('projects/{project:key}/tasks/{task:number}/categories', [TaskCategoryController::class, 'store'])->name('projects.tasks.categories.store');
    Route::post('projects/{project:key}/tasks/{task:number}/comments', [CommentController::class, 'store'])->name('projects.tasks.comments.store');
    Route::patch('projects/{project:key}/tasks/{task:number}/comments/{comment}', [CommentController::class, 'update'])
        ->scopeBindings()
        ->name('projects.tasks.comments.update');
    Route::delete('projects/{project:key}/tasks/{task:number}/comments/{comment}', [CommentController::class, 'destroy'])
        ->scopeBindings()
        ->name('projects.tasks.comments.destroy');
    Route::patch('projects/{project:key}/tasks/{task}/position', [TaskPositionController::class, 'update'])
        ->scopeBindings()
        ->name('projects.tasks.position.update');
});

require __DIR__.'/settings.php';
