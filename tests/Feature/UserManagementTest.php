<?php

use App\Enums\UserRole;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;

test('administrators can create users', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::users.create')
        ->set('name', 'New Person')
        ->set('email', 'new.person@example.com')
        ->set('password', 'Password123!')
        ->set('password_confirmation', 'Password123!')
        ->set('role', UserRole::User->value)
        ->set('is_active', true)
        ->call('save')
        ->assertHasNoErrors();

    $user = User::where('email', 'new.person@example.com')->firstOrFail();

    expect($user->name)->toBe('New Person')
        ->and($user->role)->toBe(UserRole::User)
        ->and($user->is_active)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
});

test('administrators can update users', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin);

    Livewire::test('pages::users.edit', ['user' => $user])
        ->set('name', 'Updated Name')
        ->set('email', 'updated@example.com')
        ->set('role', UserRole::Admin->value)
        ->set('is_active', false)
        ->call('save')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toBe('Updated Name')
        ->and($user->email)->toBe('updated@example.com')
        ->and($user->role)->toBe(UserRole::Admin)
        ->and($user->is_active)->toBeFalse();
});

test('administrators cannot change their own role', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::users.edit', ['user' => $admin])
        ->set('role', UserRole::User->value)
        ->call('save')
        ->assertHasErrors('role');

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});

test('administrators cannot deactivate their own account', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::users.edit', ['user' => $admin])
        ->set('is_active', false)
        ->call('save')
        ->assertHasErrors('is_active');

    expect($admin->fresh()->is_active)->toBeTrue();
});

test('administrators cannot delete themselves', function () {
    $admin = User::factory()->admin()->create();

    expect(Gate::forUser($admin)->allows('delete', $admin))->toBeFalse();
});

test('administrators can delete other users', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin);

    Livewire::test('pages::users.edit', ['user' => $user])
        ->call('deleteUser');

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
});

test('users who own projects cannot be deleted', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    Project::factory()->create(['owner_id' => $user->id]);

    $this->actingAs($admin);

    Livewire::test('pages::users.edit', ['user' => $user])
        ->call('deleteUser');

    $this->assertDatabaseHas('users', ['id' => $user->id]);
});

test('regular users cannot edit other users', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user)
        ->get(route('users.edit', $other))
        ->assertForbidden();
});
