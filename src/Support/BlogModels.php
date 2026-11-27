<?php

namespace BlogCms\Support;

use BlogCms\Models\BlogAuthorProfile;
use BlogCms\Models\BlogCategory;
use BlogCms\Models\BlogPage;
use BlogCms\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Resolves the swappable package models from config('blog-cms.models.*') and
 * owns the polymorphic aliases (morph map) for them.
 *
 * Core code should go through these helpers instead of referencing
 * BlogCms\Models\BlogPost & co. directly, so an app that extends a model
 * (config 'models.post' => App\Models\BlogPost::class) gets its own class back
 * from every query and relation.
 */
class BlogModels
{
    /** Model key in config('blog-cms.models') → package default class. */
    public const DEFAULTS = [
        'post' => BlogPost::class,
        'category' => BlogCategory::class,
        'page' => BlogPage::class,
        'author_profile' => BlogAuthorProfile::class,
    ];

    /** Morph alias → model key in config('blog-cms.models'). */
    public const ALIASES = [
        'blog_post' => 'post',
        'blog_category' => 'category',
        'blog_page' => 'page',
        'blog_author_profile' => 'author_profile',
    ];

    /** @return class-string<\Illuminate\Database\Eloquent\Model> */
    public static function resolve(string $key): string
    {
        $default = self::DEFAULTS[$key] ?? null;
        $class = config('blog-cms.models.'.$key) ?: $default;

        if (! is_string($class) || ! class_exists($class)) {
            throw new \InvalidArgumentException("blog-cms: no model class configured for [{$key}].");
        }

        return $class;
    }

    /** @return class-string<BlogPost> */
    public static function post(): string
    {
        return static::resolve('post');
    }

    /** @return class-string<BlogCategory> */
    public static function category(): string
    {
        return static::resolve('category');
    }

    /** @return class-string<BlogPage> */
    public static function page(): string
    {
        return static::resolve('page');
    }

    /** @return class-string<BlogAuthorProfile> */
    public static function authorProfile(): string
    {
        return static::resolve('author_profile');
    }

    public static function query(string $key): Builder
    {
        return static::resolve($key)::query();
    }

    /** True when the package registers its morph aliases (config blog-cms.morph_map.enabled). */
    public static function morphMapEnabled(): bool
    {
        return (bool) config('blog-cms.morph_map.enabled', false);
    }

    /**
     * alias → configured class, e.g. ['blog_post' => App\Models\BlogPost::class].
     *
     * @return array<string, class-string>
     */
    public static function morphMap(): array
    {
        $map = [];
        foreach (self::ALIASES as $alias => $key) {
            $map[$alias] = static::resolve($key);
        }

        return $map;
    }

    /** Register the aliases with Eloquent (merged with the app's own morph map). */
    public static function registerMorphMap(): void
    {
        if (static::morphMapEnabled()) {
            Relation::morphMap(static::morphMap());
        }
    }

    /**
     * Every class name that may already be stored in a polymorphic *_type
     * column for each alias: the package default FQCN, the configured class and
     * the app's legacy classes from config('blog-cms.morph_map.legacy').
     *
     * @return array<string, list<string>> alias → class names to rewrite
     */
    public static function rewriteSources(): array
    {
        $legacy = (array) config('blog-cms.morph_map.legacy', []);
        $sources = [];

        foreach (self::ALIASES as $alias => $key) {
            $classes = [self::DEFAULTS[$key], static::resolve($key)];

            foreach ($legacy as $legacyClass => $target) {
                // Accept both 'App\Models\BlogPost' => 'blog_post' and => 'post'.
                if ($target === $alias || $target === $key) {
                    $classes[] = ltrim((string) $legacyClass, '\\');
                }
            }

            $sources[$alias] = array_values(array_unique($classes));
        }

        return $sources;
    }
}
