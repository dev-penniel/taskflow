<?php

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\User;
use App\Support\LearningSettings;
use Livewire\Livewire;

test('users can browse published knowledge base articles', function () {
    $user = User::factory()->create();
    $category = KnowledgeCategory::factory()->create(['name' => 'Getting Started']);

    KnowledgeArticle::factory()->for($category, 'category')->create(['title' => 'Welcome Guide']);
    KnowledgeArticle::factory()->draft()->for($category, 'category')->create(['title' => 'Secret Draft']);

    $this->actingAs($user)
        ->get(route('help.index'))
        ->assertOk()
        ->assertSee('Getting Started')
        ->assertSee('Welcome Guide')
        ->assertDontSee('Secret Draft');
});

test('users can open a published article but not a draft', function () {
    $user = User::factory()->create();
    $published = KnowledgeArticle::factory()->create(['title' => 'Public Guide']);
    $draft = KnowledgeArticle::factory()->draft()->create(['title' => 'Private Guide']);

    $this->actingAs($user)
        ->get(route('help.show', $published))
        ->assertOk()
        ->assertSee('Public Guide');

    $this->actingAs($user)
        ->get(route('help.show', $draft))
        ->assertForbidden();
});

test('article audiences limit who can read a guide', function () {
    $user = User::factory()->create();
    $manager = User::factory()->create(['permissions' => ['manage-users']]);

    $article = KnowledgeArticle::factory()->create([
        'title' => 'Manage People',
        'audiences' => ['permissions' => ['manage-users']],
    ]);

    $this->actingAs($user)->get(route('help.index'))->assertDontSee('Manage People');
    $this->actingAs($user)->get(route('help.show', $article))->assertForbidden();

    $this->actingAs($manager)->get(route('help.index'))->assertSee('Manage People');
    $this->actingAs($manager)->get(route('help.show', $article))->assertOk();
});

test('administrators can read draft and targeted articles', function () {
    $admin = User::factory()->admin()->create();

    $article = KnowledgeArticle::factory()->draft()->create([
        'title' => 'Admin Draft',
        'audiences' => ['permissions' => ['manage-users']],
    ]);

    $this->actingAs($admin)
        ->get(route('help.show', $article))
        ->assertOk()
        ->assertSee('Admin Draft');
});

test('the help centre can search article content', function () {
    $user = User::factory()->create();

    KnowledgeArticle::factory()->create(['title' => 'Onboarding Checklist', 'body' => 'Steps for a new client.']);
    KnowledgeArticle::factory()->create(['title' => 'Website Copy', 'body' => 'Writing guidance.']);

    $this->actingAs($user);

    Livewire::test('pages::help.index')
        ->set('search', 'onboarding')
        ->assertSee('Onboarding Checklist')
        ->assertDontSee('Website Copy');
});

test('the knowledge base can be disabled for regular users', function () {
    $user = User::factory()->create();
    $admin = User::factory()->admin()->create();

    LearningSettings::update(false, true, true);

    $this->actingAs($user)
        ->get(route('help.index'))
        ->assertNotFound();

    $this->actingAs($admin)
        ->get(route('help.index'))
        ->assertOk();
});

test('contextual help links respect the knowledge base setting', function () {
    $user = User::factory()->create(['permissions' => ['create-tasks']]);

    $article = KnowledgeArticle::factory()->create([
        'title' => 'Task Guide',
        'help_key' => 'tasks',
    ]);

    $this->actingAs($user)
        ->get(route('tasks.index'))
        ->assertOk()
        ->assertSee($article->slug);

    LearningSettings::update(false, true, true);

    $this->actingAs($user)
        ->get(route('tasks.index'))
        ->assertOk()
        ->assertDontSee($article->slug);
});
