<?php

use App\Enums\Permission;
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

test('user managers cannot modify administrator accounts', function () {
    $manager = User::factory()->create(['permissions' => [Permission::ManageUsers->value]]);
    $admin = User::factory()->admin()->create();

    $this->actingAs($manager);

    $this->get(route('users.edit', $admin))->assertForbidden();

    Livewire::test('pages::users.index')
        ->assertDontSee(route('users.edit', $admin));

    expect(Gate::forUser($manager)->allows('delete', $admin))->toBeFalse();
});

test('user managers cannot grant the administrator role', function () {
    $manager = User::factory()->create(['permissions' => [Permission::ManageUsers->value]]);
    $user = User::factory()->create();

    $this->actingAs($manager);

    Livewire::test('pages::users.edit', ['user' => $user])
        ->set('role', UserRole::Admin->value)
        ->call('save')
        ->assertHasErrors('role');

    expect($user->fresh()->role)->toBe(UserRole::User);

    Livewire::test('pages::users.create')
        ->set('name', 'Escalated User')
        ->set('email', 'escalated@example.com')
        ->set('password', 'Password123!')
        ->set('password_confirmation', 'Password123!')
        ->set('role', UserRole::Admin->value)
        ->set('is_active', true)
        ->call('save')
        ->assertHasErrors('role');

    expect(User::where('email', 'escalated@example.com')->exists())->toBeFalse();
});

test('user managers cannot grant granular permissions', function () {
    $manager = User::factory()->create(['permissions' => [Permission::ManageUsers->value]]);
    $user = User::factory()->create(['permissions' => [Permission::ViewReports->value]]);

    $this->actingAs($manager);

    expect(Gate::forUser($manager)->allows('assignPermissions', User::class))->toBeFalse();

    Livewire::test('pages::users.create')
        ->set('name', 'Delegated User')
        ->set('email', 'delegated@example.com')
        ->set('password', 'Password123!')
        ->set('password_confirmation', 'Password123!')
        ->set('role', UserRole::User->value)
        ->set('is_active', true)
        ->set('permissions', [Permission::ManageBusinesses->value])
        ->call('save')
        ->assertHasNoErrors();

    $created = User::where('email', 'delegated@example.com')->firstOrFail();

    expect($created->grantedPermissions())->toBe([]);

    Livewire::test('pages::users.edit', ['user' => $user])
        ->set('permissions', [Permission::ManageBusinesses->value])
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->grantedPermissions())->toBe([Permission::ViewReports->value]);
});

test('administrators can grant granular permissions', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin);

    expect(Gate::forUser($admin)->allows('assignPermissions', User::class))->toBeTrue();

    Livewire::test('pages::users.edit', ['user' => $user])
        ->set('permissions', [Permission::ManageLearning->value, Permission::ViewReports->value])
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->grantedPermissions())
        ->toBe([Permission::ManageLearning->value, Permission::ViewReports->value]);
});

test('granular permission controls are only shown to administrators', function () {
    $manager = User::factory()->create(['permissions' => [Permission::ManageUsers->value]]);
    $user = User::factory()->create(['permissions' => [Permission::ViewReports->value]]);

    $this->actingAs($manager);

    Livewire::test('pages::users.edit', ['user' => $user])
        ->assertDontSeeHtml('wire:model="permissions"')
        ->assertSee('Only administrators can change granular permissions.')
        ->assertSee('View reports');

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::users.edit', ['user' => $user])
        ->assertSeeHtml('wire:model="permissions"');
});
