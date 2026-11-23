<?php

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::livewire('my-tasks', 'pages::my-tasks.index')->name('my-tasks.index');

    Route::middleware('can:viewAny,'.User::class)->group(function () {
        Route::livewire('users', 'pages::users.index')->name('users.index');
    });

    Route::middleware('can:create,'.User::class)->group(function () {
        Route::livewire('users/create', 'pages::users.create')->name('users.create');
    });

    Route::middleware('can:update,user')->group(function () {
        Route::livewire('users/{user}/edit', 'pages::users.edit')->name('users.edit');
    });

    Route::middleware('can:viewAny,'.Project::class)->group(function () {
        Route::livewire('projects', 'pages::projects.index')->name('projects.index');
    });

    Route::middleware('can:create,'.Project::class)->group(function () {
        Route::livewire('projects/create', 'pages::projects.create')->name('projects.create');
    });

    Route::middleware('can:update,project')->group(function () {
        Route::livewire('projects/{project}/edit', 'pages::projects.edit')->name('projects.edit');
    });

    Route::middleware('can:viewAny,'.Task::class)->group(function () {
        Route::livewire('tasks', 'pages::tasks.index')->name('tasks.index');
    });

    Route::middleware('can:create,'.Task::class)->group(function () {
        Route::livewire('tasks/create', 'pages::tasks.create')->name('tasks.create');
    });

    Route::middleware('can:update,task')->group(function () {
        Route::livewire('tasks/{task}/edit', 'pages::tasks.edit')->name('tasks.edit');
    });

    Route::livewire('tasks/{task}', 'pages::tasks.show')
        ->middleware('can:view,task')
        ->name('tasks.show');

    Route::livewire('reports', 'pages::reports.index')
        ->middleware('can:view-reports')
        ->name('reports.index');
});

require __DIR__.'/settings.php';
