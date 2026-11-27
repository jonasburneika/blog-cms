<?php

namespace BlogCms\Console;

use BlogCms\Observers\PostContentSanitizeObserver;
use BlogCms\Support\LocaleManager;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * One-off cleanup of stored posts: strips CDATA wrappers, embedded JSON-LD
 * and duplicate title H1s (new saves are cleaned automatically), moves FAQs
 * from embedded FAQPage blocks into FAQ rows when a post has none, and lets
 * the TOC observer rebuild the rendered HTML. updated_at is left alone so a
 * markup cleanup does not show up as a content change in the sitemap.
 */
class CleanPostContentCommand extends Command
{
    protected $signature = 'blog-cms:clean-content {--dry-run : List affected posts without saving}';

    protected $description = 'Strip CDATA wrappers, embedded JSON-LD and duplicate H1s from stored blog post content';

    public function handle(PostContentSanitizeObserver $sanitizer): int
    {
        $postClass = config('blog-cms.models.post');
        $changed = 0;

        $postClass::withTrashed()->orderBy('id')->each(function (Model $post) use ($sanitizer, &$changed) {
            $before = $post->getTranslations('content');
            $locales = $sanitizer->sanitize($post);

            if ($locales === []) {
                return;
            }

            $changed++;
            $sizes = array_map(
                fn ($l) => sprintf('%s %d→%d', $l, strlen((string) ($before[$l] ?? '')), strlen((string) $post->getTranslation('content', $l, false))),
                $locales,
            );
            $this->line(sprintf('#%d %s (%s)', $post->getKey(), $post->getTranslation('slug', LocaleManager::default(), true), implode(', ', $sizes)));

            if (! $this->option('dry-run')) {
                $post->timestamps = false;
                $post->save();
            }
        });

        $this->info(($this->option('dry-run') ? 'Would clean ' : 'Cleaned ').$changed.' post(s).');

        return self::SUCCESS;
    }
}
