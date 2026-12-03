<?php

namespace App\Models;

use App\Support\Audience;
use Database\Factories\KnowledgeArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $knowledge_category_id
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string $body
 * @property string|null $help_key
 * @property string|null $icon
 * @property array<string, array<int, string>>|null $audiences
 * @property bool $is_published
 * @property bool $is_featured
 * @property int $position
 * @property Carbon|null $published_at
 * @property int $view_count
 * @property-read KnowledgeCategory|null $category
 * @property-read User|null $author
 * @property-read Collection<int, KnowledgeArticle> $relatedArticles
 */
#[Fillable([
    'knowledge_category_id',
    'created_by',
    'updated_by',
    'title',
    'slug',
    'excerpt',
    'body',
    'help_key',
    'icon',
    'audiences',
    'is_published',
    'is_featured',
    'position',
    'published_at',
    'view_count',
])]
class KnowledgeArticle extends Model
{
    /** @use HasFactory<KnowledgeArticleFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audiences' => 'array',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'position' => 'integer',
            'published_at' => 'datetime',
            'view_count' => 'integer',
        ];
    }

    /**
     * Generate a unique slug and keep publish metadata aligned.
     */
    protected static function booted(): void
    {
        static::creating(function (KnowledgeArticle $article): void {
            if (blank($article->slug)) {
                $article->slug = static::uniqueSlug($article->title);
            }
        });

        static::saving(function (KnowledgeArticle $article): void {
            if ($article->is_published && $article->published_at === null) {
                $article->published_at = now();
            }

            if (! $article->is_published) {
                $article->published_at = null;
            }
        });
    }

    /**
     * Get the category the article belongs to.
     *
     * @return BelongsTo<KnowledgeCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(KnowledgeCategory::class, 'knowledge_category_id');
    }

    /**
     * Get the user who created the article.
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated the article.
     *
     * @return BelongsTo<User, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the related guides.
     *
     * @return BelongsToMany<KnowledgeArticle, $this>
     */
    public function relatedArticles(): BelongsToMany
    {
        return $this->belongsToMany(
            KnowledgeArticle::class,
            'knowledge_article_related',
            'knowledge_article_id',
            'related_article_id',
        )->withTimestamps();
    }

    /**
     * Sync the related guides for the article.
     *
     * @param  array<int, int>  $articleIds
     */
    public function syncRelatedArticles(array $articleIds): void
    {
        $this->relatedArticles()->sync(array_values(array_unique(array_map('intval', $articleIds))));
    }

    /**
     * Scope the query to published articles.
     *
     * @param  Builder<KnowledgeArticle>  $query
     * @return Builder<KnowledgeArticle>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Scope the query to featured articles.
     *
     * @param  Builder<KnowledgeArticle>  $query
     * @return Builder<KnowledgeArticle>
     */
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    /**
     * Determine whether the article is visible to the user.
     */
    public function isVisibleTo(User $user): bool
    {
        if ($user->can('manage-learning')) {
            return true;
        }

        return $this->is_published
            && Audience::matches($this->audiences, $user);
    }

    /**
     * Render the article body as safe markdown.
     */
    public function renderedBody(): string
    {
        return Str::markdown($this->body, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    /**
     * Increment the article view counter.
     */
    public function recordView(): void
    {
        $this->increment('view_count');
    }

    /**
     * Get the route key for the model.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Build a unique slug.
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'article';
        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
