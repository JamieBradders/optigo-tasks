<?php

use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProjectController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project:key}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('projects/{project:key}/settings', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::patch('projects/{project:key}', [ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project:key}', [ProjectController::class, 'destroy'])->name('projects.destroy');
});

require __DIR__.'/settings.php';
