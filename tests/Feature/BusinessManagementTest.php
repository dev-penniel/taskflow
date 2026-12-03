<?php

use App\Enums\BusinessRole;
use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\User;
use Livewire\Livewire;

test('creating a business makes the creator an active business administrator', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::businesses.create')
        ->set('name', 'Acme Works')
        ->set('description', 'A new organisation.')
        ->set('status', BusinessStatus::Active->value)
        ->call('save')
        ->assertHasNoErrors();

    $business = Business::query()->where('name', 'Acme Works')->firstOrFail();
    $member = $business->members()->whereKey($admin->id)->first();

    expect($member)->not->toBeNull()
        ->and($member->pivot->role)->toBe(BusinessRole::BusinessAdmin->value)
        ->and((bool) $member->pivot->is_active)->toBeTrue()
        ->and(session('current_business_id'))->toBe($business->id);
});

test('business administrators can update their business', function () {
    $business = Business::factory()->create(['name' => 'Old Name']);
    $administrator = User::factory()->create();

    $business->members()->attach($administrator->id, [
        'role' => BusinessRole::BusinessAdmin->value,
        'is_active' => true,
    ]);

    $this->actingAs($administrator);

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->set('name', 'New Name')
        ->set('description', 'Updated description.')
        ->set('status', BusinessStatus::Inactive->value)
        ->call('save')
        ->assertHasNoErrors();

    expect($business->fresh()->name)->toBe('New Name')
        ->and($business->fresh()->description)->toBe('Updated description.')
        ->and($business->fresh()->status)->toBe(BusinessStatus::Inactive);
});

test('regular business members cannot update a business', function () {
    $business = Business::factory()->create();
    $member = User::factory()->create();

    $business->members()->attach($member->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $this->actingAs($member)
        ->get(route('businesses.edit', $business))
        ->assertForbidden();
});

test('business administrators can add, update and remove members', function () {
    $business = Business::factory()->create();
    $administrator = User::factory()->create();
    $member = User::factory()->create();

    $business->members()->attach($administrator->id, [
        'role' => BusinessRole::BusinessAdmin->value,
        'is_active' => true,
    ]);

    $this->actingAs($administrator);

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->set('member_id', (string) $member->id)
        ->set('member_role', BusinessRole::ProjectManager->value)
        ->call('addMember')
        ->assertHasNoErrors();

    expect($business->members()->whereKey($member->id)->first()->pivot->role)
        ->toBe(BusinessRole::ProjectManager->value);

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->call('updateMemberRole', $member->id, BusinessRole::Viewer->value)
        ->assertHasNoErrors();

    expect($business->members()->whereKey($member->id)->first()->pivot->role)
        ->toBe(BusinessRole::Viewer->value);

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->call('removeMember', $member->id)
        ->assertHasNoErrors();

    expect($business->members()->whereKey($member->id)->exists())->toBeFalse();
});

test('a business cannot lose its last active administrator', function () {
    $business = Business::factory()->create();
    $administrator = User::factory()->create();

    $business->members()->attach($administrator->id, [
        'role' => BusinessRole::BusinessAdmin->value,
        'is_active' => true,
    ]);

    $this->actingAs($administrator);

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->call('toggleMember', $administrator->id)
        ->assertHasNoErrors();

    expect((bool) $business->members()->whereKey($administrator->id)->first()->pivot->is_active)
        ->toBeTrue();

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->call('removeMember', $administrator->id)
        ->assertHasNoErrors();

    expect($business->members()->whereKey($administrator->id)->exists())->toBeTrue();

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->call('updateMemberRole', $administrator->id, BusinessRole::Member->value)
        ->assertHasNoErrors();

    expect($business->members()->whereKey($administrator->id)->first()->pivot->role)
        ->toBe(BusinessRole::BusinessAdmin->value);
});

test('a business can demote an administrator when another active administrator remains', function () {
    $business = Business::factory()->create();
    $administrator = User::factory()->create();
    $secondAdministrator = User::factory()->create();

    $business->members()->attach($administrator->id, [
        'role' => BusinessRole::BusinessAdmin->value,
        'is_active' => true,
    ]);

    $business->members()->attach($secondAdministrator->id, [
        'role' => BusinessRole::BusinessAdmin->value,
        'is_active' => true,
    ]);

    $this->actingAs($administrator);

    Livewire::test('pages::businesses.edit', ['business' => $business])
        ->call('updateMemberRole', $administrator->id, BusinessRole::Member->value)
        ->assertHasNoErrors();

    expect($business->members()->whereKey($administrator->id)->first()->pivot->role)
        ->toBe(BusinessRole::Member->value);
});

test('businesses from other organisations are isolated', function () {
    $business = Business::factory()->create();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->get(route('businesses.edit', $business))
        ->assertForbidden();

    expect($outsider->accessibleBusinesses()->pluck('id'))
        ->not->toContain($business->id);
});

test('inactive businesses are hidden from regular members', function () {
    $business = Business::factory()->inactive()->create();
    $member = User::factory()->create();

    $business->members()->attach($member->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => true,
    ]);

    $this->actingAs($member)
        ->get(route('businesses.edit', $business))
        ->assertForbidden();

    expect($business->isAccessibleBy($member))->toBeFalse()
        ->and($member->accessibleBusinesses()->pluck('id'))->not->toContain($business->id);
});

test('inactive business memberships cannot access the business', function () {
    $business = Business::factory()->create();
    $member = User::factory()->create();

    $business->members()->attach($member->id, [
        'role' => BusinessRole::Member->value,
        'is_active' => false,
    ]);

    expect($business->isAccessibleBy($member))->toBeFalse();
});
