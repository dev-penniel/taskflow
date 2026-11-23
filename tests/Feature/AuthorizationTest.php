<?php

use App\Models\User;

test('guests are redirected to the login page for protected pages', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with([
    'dashboard',
    'my-tasks.index',
    'users.index',
    'users.create',
    'projects.index',
    'projects.create',
    'tasks.index',
    'tasks.create',
    'reports.index',
]);

test('regular users cannot access administrative pages', function (string $route) {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route($route))->assertForbidden();
})->with([
    'users.index',
    'users.create',
    'projects.index',
    'projects.create',
    'tasks.index',
    'tasks.create',
    'reports.index',
]);

test('administrators can access administrative pages', function (string $route) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get(route($route))->assertOk();
})->with([
    'users.index',
    'users.create',
    'projects.index',
    'projects.create',
    'tasks.index',
    'tasks.create',
    'reports.index',
]);

test('inactive users are logged out and redirected to login', function () {
    $user = User::factory()->inactive()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('inactive users cannot authenticate', function () {
    $user = User::factory()->inactive()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrorsIn('email');

    $this->assertGuest();
});
