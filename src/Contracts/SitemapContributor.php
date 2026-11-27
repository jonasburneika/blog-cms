<?php

namespace BlogCms\Contracts;

use Spatie\Sitemap\Sitemap;

/**
 * Adds app-owned URLs (calculators, landing pages, …) to the sitemap built by
 * BlogCms\Support\SitemapBuilder. List implementations in
 * config('blog-cms.sitemap.contributors'); they are resolved from the container.
 *
 * Return null after adding tags to $sitemap yourself, or return an iterable of
 * URL strings / Spatie\Sitemap\Tags\Url objects for the builder to add.
 */
interface SitemapContributor
{
    /** @return iterable<string|\Spatie\Sitemap\Tags\Url>|null */
    public function contribute(Sitemap $sitemap, bool $multilingual): ?iterable;
}
