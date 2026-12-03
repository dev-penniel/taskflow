<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->string('type')->default('string');
            $table->string('group')->default('general')->index();
            $table->timestamps();
        });

        Schema::create('knowledge_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->string('color')->default('brand');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('knowledge_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_category_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->string('help_key')->nullable()->unique();
            $table->string('icon')->nullable();
            $table->json('audiences')->nullable();
            $table->boolean('is_published')->default(false)->index();
            $table->boolean('is_featured')->default(false)->index();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('published_at')->nullable()->index();
            $table->unsignedInteger('view_count')->default(0);
            $table->timestamps();

            $table->index(['knowledge_category_id', 'is_published']);
        });

        Schema::create('knowledge_article_related', function (Blueprint $table) {
            $table->id();
            $table->foreignId('knowledge_article_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_article_id')->constrained('knowledge_articles')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['knowledge_article_id', 'related_article_id'], 'knowledge_related_unique');
        });

        Schema::create('tutorials', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('icon')->nullable();
            $table->json('audiences')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->boolean('auto_introduce')->default(false)->index();
            $table->unsignedInteger('position')->default(0);
            $table->unsignedSmallInteger('estimated_minutes')->nullable();
            $table->timestamps();
        });

        Schema::create('tutorial_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tutorial_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('body');
            $table->string('target_selector')->nullable();
            $table->string('route_pattern')->nullable();
            $table->json('audiences')->nullable();
            $table->string('placement')->default('auto');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['tutorial_id', 'position']);
        });

        Schema::create('tutorial_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tutorial_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('current_step')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'tutorial_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tutorial_progress');
        Schema::dropIfExists('tutorial_steps');
        Schema::dropIfExists('tutorials');
        Schema::dropIfExists('knowledge_article_related');
        Schema::dropIfExists('knowledge_articles');
        Schema::dropIfExists('knowledge_categories');
        Schema::dropIfExists('settings');
    }
};
