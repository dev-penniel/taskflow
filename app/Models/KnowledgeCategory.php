<?php

namespace App\Models;

use Database\Factories\KnowledgeCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $icon
 * @property string $color
 * @property int $position
 * @property bool $is_active
 * @property-read Collection<int, KnowledgeArticle> $articles
 */
#[Fillable(['name', 'slug', 'description', 'icon', 'color', 'position', 'is_active'])]
class KnowledgeCategory extends Model
{
    /** @use HasFactory<KnowledgeCategoryFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Generate a unique slug for the category.
     */
    protected static function booted(): void
    {
        static::creating(function (KnowledgeCategory $category): void {
            if (filled($category->slug)) {
                return;
            }

            $category->slug = static::uniqueSlug($category->name);
        });
    }

    /**
     * Get the articles in the category.
     *
     * @return HasMany<KnowledgeArticle, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(KnowledgeArticle::class);
    }

    /**
     * Scope the query to active categories.
     *
     * @param  Builder<KnowledgeCategory>  $query
     * @return Builder<KnowledgeCategory>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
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
    public static function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }
}
