# Changelog

All notable changes to `burneika/blog-cms`. Versions follow semver.

## [Unreleased]

## [1.21.0]

Upgrade notes: `blog.url_prefix` (v1.19.0) and `admin.path` (v1.18.0) keep their defaults (`''` / `admin`), so existing URLs don't change. The morph map is opt-in.

### Added
- `HasCoverImage` concern on `BlogPost` and `BlogCategory`: `coverUrl($conversion, $collection)` falls back to the original when a conversion wasn't generated, and `coverSrcset($collection)` builds a srcset from the generated conversions plus the original.
- Optional morph map (`blog-cms.morph_map.enabled`, env `BLOG_CMS_MORPH_MAP`). The aliases are `blog_post`, `blog_category`, `blog_page` and `blog_author_profile`. The `blog-cms:morph-map {--dry-run} {--revert} {--force}` command rewrites stored `*_type` values in media and `blog_autoseo_map` from package, configured and legacy (`morph_map.legacy`) class names.
- `BlogCms\Support\BlogModels`: one place to resolve `config('blog-cms.models.*')`, with the new optional key `models.author_profile`.
- Sitemap extension point: `blog-cms.sitemap.contributors` (classes implementing `BlogCms\Contracts\SitemapContributor`, or invokable) and `SitemapBuilder::extend(callable)`. Both builders run them.
- Config `media.queue_conversions` and `media.cover_fallback_width`. `media.conversions` sizes are now applied.
- Testbench/PHPUnit test suite (`vendor/bin/phpunit`).
- README: the root-level routes a consumer's catch-all must exclude, built from `AdminPath::prefix()` and the route config.

### Changed
- Cover and avatar conversions (`thumb`/`preview`) are generated synchronously (`nonQueued()`) unless `media.queue_conversions` is true. Queued conversions without a worker used to give 404 images.
- Stored slugs are never regenerated or dropped on update. A title edit, or `slug: null` on update, keeps every locale's slug. Only an explicit non-empty slug changes it.
- Core queries and relations resolve the post, category, page and author-profile classes from config instead of hard-coding `BlogCms\Models\*`. Child relations name `blog_post_id` / `blog_category_id` explicitly.
- `AutoSeoMapping.local_type` stores `getMorphClass()`. That is unchanged while the morph map is off.
- `BlogAuthorProfile::avatarUrl($conversion)` falls back to the original image.
- `make_blog_posts_translatable` wraps legacy rows under their `locale` only if it is configured, and under `default_locale` otherwise. On fresh installs the `blog_posts.locale` column default follows `default_locale` instead of `'lt'`.

### Removed
- The `blog-assets` publish tag. It pointed at a `resources/dist` directory that doesn't exist.

## [1.20.0]

### Added
- MCP server (Claude connector) with Passport sign-in, `blog-cms:mcp-install`, media upload, full post API fields.
- Post content cleanup on save (`PostContentSanitizer`) and `blog-cms:clean-content`.
