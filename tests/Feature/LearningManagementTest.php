<?php

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\Tutorial;
use App\Models\TutorialProgress;
use App\Models\User;
use App\Support\LearningSettings;
use Livewire\Livewire;

test('regular users cannot open learning management pages', function (string $route) {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route($route))
        ->assertForbidden();
})->with([
    'learning.articles.index',
    'learning.articles.create',
    'learning.categories.index',
    'learning.tutorials.index',
    'learning.tutorials.create',
    'learning.settings',
]);

test('users with the manage learning permission can open learning management pages', function () {
    $manager = User::factory()->create(['permissions' => ['manage-learning']]);

    $this->actingAs($manager)
        ->get(route('learning.articles.index'))
        ->assertOk();

    $this->actingAs($manager)
        ->get(route('learning.settings'))
        ->assertOk();
});

test('administrators can create and publish an article', function () {
    $admin = User::factory()->admin()->create();
    $category = KnowledgeCategory::factory()->create();

    $this->actingAs($admin);

    Livewire::test('pages::learning.articles.form')
        ->set('title', 'A New Guide')
        ->set('knowledge_category_id', $category->id)
        ->set('excerpt', 'A short summary.')
        ->set('body', '## First step')
        ->set('help_key', 'a-new-guide')
        ->set('is_published', true)
        ->set('is_featured', true)
        ->set('audiences', ['permissions' => ['view-reports']])
        ->call('save')
        ->assertHasNoErrors();

    $article = KnowledgeArticle::query()->where('title', 'A New Guide')->firstOrFail();

    expect($article->is_published)->toBeTrue()
        ->and($article->is_featured)->toBeTrue()
        ->and($article->published_at)->not->toBeNull()
        ->and($article->help_key)->toBe('a-new-guide')
        ->and($article->audiences['permissions'])->toBe(['view-reports']);
});

test('administrators can update an article', function () {
    $admin = User::factory()->admin()->create();
    $article = KnowledgeArticle::factory()->create(['title' => 'Old Title']);

    $this->actingAs($admin);

    Livewire::test('pages::learning.articles.form', ['article' => $article])
        ->set('title', 'Updated Title')
        ->set('body', 'Updated body.')
        ->set('is_published', false)
        ->call('save')
        ->assertHasNoErrors();

    $article->refresh();

    expect($article->title)->toBe('Updated Title')
        ->and($article->is_published)->toBeFalse()
        ->and($article->published_at)->toBeNull();
});

test('administrators can delete an article', function () {
    $admin = User::factory()->admin()->create();
    $article = KnowledgeArticle::factory()->create();

    $this->actingAs($admin);

    Livewire::test('pages::learning.articles.form', ['article' => $article])
        ->call('delete');

    expect(KnowledgeArticle::query()->whereKey($article->id)->exists())->toBeFalse();
});

test('administrators can create and delete a category', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::learning.categories.index')
        ->set('name', 'Billing')
        ->set('description', 'Invoices and payments.')
        ->set('color', 'mint')
        ->call('save')
        ->assertHasNoErrors();

    $category = KnowledgeCategory::query()->where('name', 'Billing')->firstOrFail();

    expect($category->slug)->toBe('billing')
        ->and($category->color)->toBe('mint');

    Livewire::test('pages::learning.categories.index')
        ->call('delete', $category->id);

    expect(KnowledgeCategory::query()->whereKey($category->id)->exists())->toBeFalse();
});

test('administrators can create a tutorial with steps and an audience', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    Livewire::test('pages::learning.tutorials.form')
        ->set('title', 'A New Tour')
        ->set('description', 'Learn the basics.')
        ->set('audiences', ['permissions' => ['create-tasks']])
        ->set('auto_introduce', true)
        ->set('steps.0.title', 'First step')
        ->set('steps.0.body', 'Look at the dashboard.')
        ->set('steps.0.target_selector', '#quick-actions')
        ->set('steps.0.route_pattern', 'dashboard')
        ->set('steps.0.placement', 'bottom')
        ->call('save')
        ->assertHasNoErrors();

    $tutorial = Tutorial::query()->where('title', 'A New Tour')->firstOrFail();

    expect($tutorial->is_active)->toBeTrue()
        ->and($tutorial->auto_introduce)->toBeTrue()
        ->and($tutorial->audiences['permissions'])->toBe(['create-tasks'])
        ->and($tutorial->steps)->toHaveCount(1)
        ->and($tutorial->steps->first()->target_selector)->toBe('#quick-actions');
});

test('administrators can toggle article publishing and tutorial availability', function () {
    $admin = User::factory()->admin()->create();
    $article = KnowledgeArticle::factory()->create(['is_published' => true]);
    $tutorial = Tutorial::factory()->create(['is_active' => true, 'auto_introduce' => false]);

    $this->actingAs($admin);

    Livewire::test('pages::learning.articles.index')
        ->call('togglePublished', $article->id);

    expect($article->fresh()->is_published)->toBeFalse();

    Livewire::test('pages::learning.tutorials.index')
        ->call('toggleActive', $tutorial->id)
        ->call('toggleAutoIntroduce', $tutorial->id);

    $tutorial->refresh();

    expect($tutorial->is_active)->toBeFalse()
        ->and($tutorial->auto_introduce)->toBeTrue();
});

test('administrators can reset tutorial progress', function () {
    $admin = User::factory()->admin()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialProgress::factory()->for($tutorial)->count(2)->create();

    $this->actingAs($admin);

    Livewire::test('pages::learning.tutorials.index')
        ->call('resetProgress', $tutorial->id);

    expect(TutorialProgress::query()->where('tutorial_id', $tutorial->id)->count())->toBe(0);
});

test('administrators can save learning settings and reset all progress', function () {
    $admin = User::factory()->admin()->create();
    $tutorial = Tutorial::factory()->create();

    TutorialProgress::factory()->for($tutorial)->count(2)->create();

    $this->actingAs($admin);

    Livewire::test('pages::learning.settings')
        ->set('knowledgeBaseEnabled', false)
        ->set('tutorialsEnabled', false)
        ->set('autoIntroduceTutorials', false)
        ->call('save')
        ->call('resetAllProgress')
        ->assertHasNoErrors();

    expect(LearningSettings::knowledgeBaseEnabled())->toBeFalse()
        ->and(LearningSettings::tutorialsEnabled())->toBeFalse()
        ->and(LearningSettings::autoIntroduceTutorials())->toBeFalse()
        ->and(TutorialProgress::query()->count())->toBe(0);
});

test('learning management is hidden from users without permission', function () {
    $user = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Learning settings');

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Learning settings');
});
