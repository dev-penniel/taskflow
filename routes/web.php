<?php

use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BusinessSwitchController;
use App\Http\Controllers\TutorialLaunchController;
use App\Http\Middleware\EnsureLearningEnabled;
use App\Models\Board;
use App\Models\Business;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::post('businesses/{business}/switch', BusinessSwitchController::class)->name('businesses.switch');

    Route::get('attachments/{attachment}/download', [AttachmentController::class, 'download'])->name('attachments.download');
    Route::get('attachments/{attachment}/preview', [AttachmentController::class, 'preview'])->name('attachments.preview');

    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::livewire('my-tasks', 'pages::my-tasks.index')->name('my-tasks.index');

    Route::livewire('notifications', 'pages::notifications.index')->name('notifications.index');

    Route::livewire('settings/notifications', 'pages::settings.notifications')
        ->name('notifications.edit');

    Route::get('help/tutorials/{tutorial:slug}/start', TutorialLaunchController::class)
        ->name('help.tutorials.start');

    Route::middleware(EnsureLearningEnabled::class)->group(function () {
        Route::livewire('help', 'pages::help.index')->name('help.index');

        Route::livewire('help/{article:slug}', 'pages::help.show')->name('help.show');
    });

    Route::middleware('can:manage-learning')->prefix('manage/learning')->name('learning.')->group(function () {
        Route::livewire('articles', 'pages::learning.articles.index')->name('articles.index');
        Route::livewire('articles/create', 'pages::learning.articles.form')->name('articles.create');
        Route::livewire('articles/{article}/edit', 'pages::learning.articles.form')->name('articles.edit');

        Route::livewire('categories', 'pages::learning.categories.index')->name('categories.index');

        Route::livewire('tutorials', 'pages::learning.tutorials.index')->name('tutorials.index');
        Route::livewire('tutorials/create', 'pages::learning.tutorials.form')->name('tutorials.create');
        Route::livewire('tutorials/{tutorial}/edit', 'pages::learning.tutorials.form')->name('tutorials.edit');

        Route::get('tutorials/{tutorial:slug}/preview', [TutorialLaunchController::class, 'preview'])
            ->name('tutorials.preview');

        Route::livewire('settings', 'pages::learning.settings')->name('settings');
    });

    Route::middleware('can:viewAny,'.Business::class)->group(function () {
        Route::livewire('businesses', 'pages::businesses.index')->name('businesses.index');
    });

    Route::middleware('can:create,'.Business::class)->group(function () {
        Route::livewire('businesses/create', 'pages::businesses.create')->name('businesses.create');
    });

    Route::middleware('can:update,business')->group(function () {
        Route::livewire('businesses/{business}/edit', 'pages::businesses.edit')->name('businesses.edit');
    });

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

    Route::livewire('projects/{project}', 'pages::projects.show')
        ->middleware('can:view,project')
        ->name('projects.show');

    Route::middleware('can:update,project')->group(function () {
        Route::livewire('projects/{project}/edit', 'pages::projects.edit')->name('projects.edit');
    });

    Route::middleware('can:viewAny,'.Board::class)->group(function () {
        Route::livewire('boards', 'pages::boards.index')->name('boards.index');
    });

    Route::middleware('can:create,'.Board::class)->group(function () {
        Route::livewire('boards/create', 'pages::boards.create')->name('boards.create');
    });

    Route::livewire('boards/{board}', 'pages::boards.show')
        ->middleware('can:view,board')
        ->name('boards.show');

    Route::middleware('can:update,board')->group(function () {
        Route::livewire('boards/{board}/edit', 'pages::boards.edit')->name('boards.edit');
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
