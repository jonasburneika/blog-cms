<?php

namespace BlogCms\Models\Concerns;

use BlogCms\Support\LocaleManager;
use Illuminate\Support\Str;

/**
 * Generates a slug per enabled locale from the translated title.
 *
 * Replaces spatie/laravel-sluggable (which doesn't combine cleanly with
 * translatable JSON slugs). Both `title` and `slug` must be listed in the
 * model's `$translatable`.
 *
 * Slugs are generated once per locale (on create, or the first time a locale
 * gets a title) and are never regenerated afterwards: a title edit keeps the
 * existing slug, and a slug blanked out on update (e.g. an API/form sending
 * `slug: null`) is restored from the stored value, so published URLs stay
 * stable. Only an explicit, non-empty new slug changes the URL (the old one is
 * then recorded by UrlHistoryRecorder).
 */
trait HasTranslatableSlug
{
    public static function bootHasTranslatableSlug(): void
    {
        static::saving(function ($model) {
            $model->generateTranslatableSlugs();
        });
    }

    public function generateTranslatableSlugs(): void
    {
        $source = $this->slugSourceField();
        $stored = $this->storedSlugs();

        // Keep every slug the row already had: an update that blanks a locale's
        // slug must not drop or regenerate it (this covers disabled locales too).
        foreach ($stored as $locale => $slug) {
            if (! $this->getTranslation('slug', $locale, false)) {
                $this->setTranslation('slug', $locale, $slug);
            }
        }

        foreach (LocaleManager::all() as $locale) {
            // Respect a slug that already exists or that the editor set.
            if ($this->getTranslation('slug', $locale, false)) {
                continue;
            }

            $title = $this->getTranslation($source, $locale, false);
            if (! $title) {
                continue;
            }

            $this->setTranslation('slug', $locale, $this->uniqueSlug(Str::slug($title), $locale));
        }
    }

    /**
     * Non-empty slugs as persisted in the database (empty for a new model).
     *
     * @return array<string, string>
     */
    protected function storedSlugs(): array
    {
        if (! $this->exists) {
            return [];
        }

        $raw = $this->getRawOriginal('slug');
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);

        if (! is_array($decoded)) {
            // A pre-translatable scalar slug: treat it as the default locale's.
            return is_string($raw) && $raw !== '' ? [LocaleManager::default() => $raw] : [];
        }

        return array_filter($decoded, fn ($slug) => is_string($slug) && $slug !== '');
    }

    /**
     * Public entry for callers that set slugs explicitly (e.g. importers):
     * slugify $base and de-collide it against other rows for $locale. The
     * current model is excluded, so re-applying a model's own slug is stable.
     */
    public function uniqueSlugFor(string $base, string $locale): string
    {
        return $this->uniqueSlug(Str::slug($base), $locale);
    }

    protected function uniqueSlug(string $base, string $locale): string
    {
        $base = $base !== '' ? $base : 'n-a';
        $slug = $base;
        $suffix = 1;

        while ($this->slugExistsForLocale($slug, $locale)) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    protected function slugExistsForLocale(string $slug, string $locale): bool
    {
        return static::query()
            ->where("slug->{$locale}", $slug)
            ->when($this->exists, fn ($q) => $q->whereKeyNot($this->getKey()))
            ->withoutGlobalScopes()
            ->exists();
    }

    /** Translatable attribute the slug is derived from. */
    protected function slugSourceField(): string
    {
        return 'title';
    }
}
