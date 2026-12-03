<?php

use App\Models\Tutorial;
use App\Models\TutorialProgress;
use App\Models\TutorialStep;
use App\Models\User;
use App\Support\LearningSettings;
use Livewire\Livewire;

test('tutorials only appear for users who match the audience', function () {
    $user = User::factory()->create();
    $manager = User::factory()->create(['permissions' => ['manage-users']]);

    Tutorial::factory()->create([
        'title' => 'Everyone Tour',
    ]);

    Tutorial::factory()->create([
        'title' => 'Manager Tour',
        'audiences' => ['permissions' => ['manage-users']],
    ]);

    $this->actingAs($user)
        ->get(route('help.index'))
        ->assertSee('Everyone Tour')
        ->assertDontSee('Manager Tour');

    $this->actingAs($manager)
        ->get(route('help.index'))
        ->assertSee('Everyone Tour')
        ->assertSee('Manager Tour');
});

test('tutorial steps are filtered by the current user', function () {
    $user = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create([
        'title' => 'Everyone step',
        'route_pattern' => null,
        'position' => 0,
    ]);

    TutorialStep::factory()->for($tutorial)->create([
        'title' => 'Admin step',
        'route_pattern' => null,
        'audiences' => ['permissions' => ['manage-users']],
        'position' => 1,
    ]);

    expect($tutorial->visibleStepsFor($user))->toHaveCount(1)
        ->and($tutorial->visibleStepsFor($admin))->toHaveCount(2);
});

test('launching a tutorial stores it in the session and redirects to its first page', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => 'dashboard']);

    $this->actingAs($user)
        ->get(route('help.tutorials.start', $tutorial))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('tutorial.active_id', $tutorial->id)
        ->assertSessionHas('tutorial.preview', false);
});

test('launching a tutorial redirects to the first step the user can see', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create([
        'route_pattern' => 'users.index',
        'audiences' => ['permissions' => ['manage-users']],
        'position' => 0,
    ]);

    TutorialStep::factory()->for($tutorial)->create([
        'route_pattern' => 'dashboard',
        'position' => 1,
    ]);

    $this->actingAs($user)
        ->get(route('help.tutorials.start', $tutorial))
        ->assertRedirect(route('dashboard'));
});

test('inactive tutorials cannot be launched', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->inactive()->create();

    $this->actingAs($user)
        ->get(route('help.tutorials.start', $tutorial))
        ->assertForbidden();
});

test('the tutorial player records progress and completion', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => null, 'position' => 0]);
    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => null, 'position' => 1]);

    $this->actingAs($user);
    session([
        'tutorial.active_id' => $tutorial->id,
        'tutorial.preview' => false,
    ]);

    $component = Livewire::test('tutorial-player')
        ->assertSet('visible', true)
        ->assertSet('stepIndex', 0)
        ->call('next')
        ->assertSet('stepIndex', 1);

    expect(TutorialProgress::query()->where('user_id', $user->id)->where('tutorial_id', $tutorial->id)->firstOrFail()->current_step)
        ->toBe(1);

    $component->call('next')
        ->assertSet('tutorialId', null)
        ->assertSet('visible', false);

    $progress = TutorialProgress::query()->where('user_id', $user->id)->where('tutorial_id', $tutorial->id)->firstOrFail();

    expect($progress->completed_at)->not->toBeNull()
        ->and($progress->current_step)->toBe(2)
        ->and(session('tutorial.active_id'))->toBeNull();
});

test('the tutorial player can dismiss a tutorial', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => null]);

    $this->actingAs($user);
    session([
        'tutorial.active_id' => $tutorial->id,
        'tutorial.preview' => false,
    ]);

    Livewire::test('tutorial-player')->call('dismiss');

    $progress = TutorialProgress::query()->where('user_id', $user->id)->where('tutorial_id', $tutorial->id)->firstOrFail();

    expect($progress->dismissed_at)->not->toBeNull()
        ->and(session('tutorial.active_id'))->toBeNull();
});

test('restarting a completed tutorial resets its progress', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => null, 'position' => 0]);
    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => null, 'position' => 1]);

    TutorialProgress::factory()->for($user)->for($tutorial)->completed()->create([
        'current_step' => 2,
    ]);

    $this->actingAs($user);
    session([
        'tutorial.active_id' => $tutorial->id,
        'tutorial.preview' => false,
    ]);

    Livewire::test('tutorial-player')
        ->assertSet('stepIndex', 0)
        ->call('restart')
        ->assertSet('stepIndex', 0);

    $progress = TutorialProgress::query()->where('user_id', $user->id)->where('tutorial_id', $tutorial->id)->firstOrFail();

    expect($progress->completed_at)->toBeNull()
        ->and($progress->current_step)->toBe(0);
});

test('previewing a tutorial does not store progress', function () {
    $admin = User::factory()->admin()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => null]);

    $this->actingAs($admin);
    session([
        'tutorial.active_id' => $tutorial->id,
        'tutorial.preview' => true,
    ]);

    Livewire::test('tutorial-player')
        ->assertSet('preview', true)
        ->assertSet('visible', true)
        ->call('next');

    expect(TutorialProgress::query()->count())->toBe(0);
});

test('users who disabled tutorials cannot open the player', function () {
    $user = User::factory()->create([
        'tutorial_preferences' => ['enabled' => false, 'auto_intro' => true],
    ]);
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => null]);

    $this->actingAs($user);
    session([
        'tutorial.active_id' => $tutorial->id,
        'tutorial.preview' => false,
    ]);

    Livewire::test('tutorial-player')
        ->assertSet('tutorialId', null)
        ->assertSet('visible', false);

    expect(session('tutorial.active_id'))->toBeNull();
});

test('global tutorial settings disable launching for regular users', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => 'dashboard']);

    LearningSettings::update(true, false, true);

    $this->actingAs($user)
        ->get(route('help.tutorials.start', $tutorial))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('help.index'))
        ->assertOk()
        ->assertDontSee($tutorial->title);
});

test('tutorials remain available when the knowledge base is disabled', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => 'dashboard']);

    LearningSettings::update(false, true, true);

    $this->actingAs($user)
        ->get(route('help.tutorials.start', $tutorial))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('tutorial.active_id', $tutorial->id);

    $this->actingAs($user)
        ->get(route('tutorials.edit'))
        ->assertOk()
        ->assertSee($tutorial->title);
});

test('administrators can preview tutorials while tutorials are disabled', function () {
    $admin = User::factory()->admin()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => 'dashboard']);

    LearningSettings::update(true, false, true);

    $this->actingAs($admin)
        ->get(route('learning.tutorials.preview', $tutorial))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('tutorial.preview', true);
});

test('users who disabled tutorials cannot start one from a direct link', function () {
    $user = User::factory()->create([
        'tutorial_preferences' => [
            'enabled' => false,
            'auto_intro' => true,
            'onboarding_prompt_dismissed' => false,
        ],
    ]);
    $tutorial = Tutorial::factory()->create();

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => 'dashboard']);

    $this->actingAs($user)
        ->get(route('help.tutorials.start', $tutorial))
        ->assertForbidden();
});

test('users can save their tutorial preferences and reset progress', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialProgress::factory()->for($user)->for($tutorial)->create();

    $this->actingAs($user);

    Livewire::test('pages::settings.tutorials')
        ->set('enabled', false)
        ->set('autoIntro', false)
        ->call('save')
        ->call('resetMyProgress')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->wantsTutorials())->toBeFalse()
        ->and($user->wantsTutorialAutoIntro())->toBeFalse()
        ->and($user->tutorialProgress()->count())->toBe(0);
});

test('the dashboard offers a first-time tutorial until it is dismissed', function () {
    $user = User::factory()->create();
    $tutorial = Tutorial::factory()->autoIntroduce()->create([
        'title' => 'Welcome Walkthrough',
    ]);

    TutorialStep::factory()->for($tutorial)->create(['route_pattern' => 'dashboard']);

    $this->actingAs($user);

    Livewire::test('pages::dashboard')
        ->assertSee('Welcome tour')
        ->assertSee('Welcome Walkthrough')
        ->call('dismissOnboardingPrompt');

    expect($user->fresh()->hasDismissedOnboardingPrompt())->toBeTrue();

    Livewire::test('pages::dashboard')
        ->assertDontSee('Welcome tour');
});
