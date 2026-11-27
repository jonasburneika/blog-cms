<?php

namespace BlogCms\Observers;

use BlogCms\Support\LocaleManager;
use BlogCms\Support\PostContentSanitizer;
use Illuminate\Database\Eloquent\Model;
use WeakMap;

/**
 * Cosmetic cleanup, not an XSS filter (see PostContentSanitizer). Guest HTML
 * reaches this already cleaned by PostContentSanitizer::cleanUntrusted(), a
 * fixpoint of clean(), so nothing here alters sanitized output.
 *
 * Strips content-pipeline leftovers (CDATA wrapper, embedded JSON-LD, an H1
 * repeating the title) from every locale's content on save — admin, API,
 * AutoSEO import and MCP alike. Registered before the TOC observer so the
 * table of contents is built from the clean HTML.
 *
 * FAQ questions found in an embedded FAQPage block are kept: when the post
 * has no FAQ rows yet they become BlogPostFaq rows (default-locale content,
 * since FAQ rows are not per-locale), so SchemaBuilder still outputs them.
 */
class PostContentSanitizeObserver
{
    /** @var WeakMap<Model, list<array{question: string, answer: string}>> */
    protected static WeakMap $pendingFaqs;

    public function saving(Model $post): void
    {
        if (config('blog-cms.content.sanitize', true) && $post->isDirty(['content', 'title'])) {
            $this->sanitize($post);
        }
    }

    /**
     * Clean every locale's content in memory (no save). Returns the locales
     * that changed. FAQ rows found in embedded FAQPage JSON-LD are created on
     * the next save (saved()).
     *
     * @return list<string>
     */
    public function sanitize(Model $post): array
    {
        $changed = [];
        $default = LocaleManager::default();

        foreach (array_keys($post->getTranslations('content')) as $locale) {
            $html = (string) $post->getTranslation('content', $locale, false);
            $title = (string) $post->getTranslation('title', $locale, true);

            if (! PostContentSanitizer::isDirty($html, $title)) {
                continue;
            }

            if ($locale === $default && config('blog-cms.content.import_schema_faqs', true)) {
                if ($faqs = PostContentSanitizer::embeddedFaqs($html)) {
                    self::pending()[$post] = $faqs;
                }
            }

            $post->setTranslation('content', $locale, PostContentSanitizer::clean($html, $title));
            $changed[] = $locale;
        }

        return $changed;
    }

    public function saved(Model $post): void
    {
        $pending = self::pending();
        if (! isset($pending[$post])) {
            return;
        }

        $faqs = $pending[$post];
        unset($pending[$post]);

        if (method_exists($post, 'faqs') && ! $post->faqs()->exists()) {
            foreach ($faqs as $position => $faq) {
                $post->faqs()->create($faq + ['sort_order' => $position]);
            }
        }
    }

    protected static function pending(): WeakMap
    {
        return self::$pendingFaqs ??= new WeakMap;
    }
}
